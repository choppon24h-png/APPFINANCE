/**
 * Leitura de boletos, contas e cupons no navegador.
 *
 * Ordem da leitura (do mais barato para o mais caro):
 *  1. código de barras/QR com zxing-wasm (ITF do boleto e QR da NFC-e);
 *  2. OCR local com PaddleOCR PP-OCRv6 tiny (ppu-paddle-ocr + onnxruntime-web),
 *     modelos servidos pelo próprio site em /assets/ocr/v6-tiny/;
 *  3. Tesseract como reserva, só se o PaddleOCR não carregar (navegador antigo);
 *  4. OCR reserva no servidor (OCR.space), quando configurado;
 *  5. leitura com IA (Claude/Gemini), quando o plano libera a funcionalidade —
 *     o arquivo vai junto no POST e o servidor decide se pode usar.
 *
 * O resultado sempre volta no mesmo formato, com `reader`, `field_sources`,
 * `payments[]` e os avisos de cota.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-doc-reader]');
    if (!root) return;

    var form = root.closest('form');
    var readUrl = root.dataset.readUrl || '/lancamentos/ler-documento';
    var csrf = root.dataset.csrf || '';
    var maxMb = parseInt(root.dataset.maxMb || '10', 10);
    var aiEnabled = root.dataset.aiEnabled === '1';
    var aiRemaining = root.dataset.aiRemaining === '' ? null : parseInt(root.dataset.aiRemaining, 10);
    var aiLabel = root.dataset.aiLabel || 'Leitura com IA';

    var fileInput = root.querySelector('[data-doc-file]');
    var cameraInput = root.querySelector('[data-doc-camera-file]');
    var drop = root.querySelector('[data-doc-drop]');
    var statusBox = root.querySelector('[data-doc-status]');
    var statusText = root.querySelector('[data-doc-status-text]');
    var progress = root.querySelector('[data-doc-progress]');
    var resultBox = root.querySelector('[data-doc-result]');
    var codeBox = root.querySelector('[data-doc-code-box]');
    var codeInput = root.querySelector('[data-doc-code]');
    var pendingFile = null;
    var busy = false;

    var CDN = {
        pdf: '/assets/ocr/v6-tiny/pdf.min.js',
        pdfWorker: '/assets/ocr/v6-tiny/pdf.worker.min.js',
        pdfCdn: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js',
        pdfWorkerCdn: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js',
        tesseract: 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js'
    };

    // Leitor gratuito (PaddleOCR + zxing-wasm) servido pelo próprio site.
    var LEITOR = {
        script: '/assets/ocr/v6-tiny/somase-leitor.js',
        versao: 'v6-tiny',
        lentoMs: 12000
    };

    var MAX_AI_SIDE = 2576;

    function log() {
        if (window.console && console.debug) {
            console.debug.apply(console, ['[leitor]'].concat(Array.prototype.slice.call(arguments)));
        }
    }

    function loadScript(url, globalName) {
        if (globalName && window[globalName]) return Promise.resolve(window[globalName]);
        return new Promise(function (resolve, reject) {
            var existing = document.querySelector('script[src="' + url + '"]');
            if (existing) {
                existing.addEventListener('load', function () { resolve(globalName ? window[globalName] : true); });
                existing.addEventListener('error', reject);
                return;
            }
            var s = document.createElement('script');
            s.src = url;
            s.async = true;
            s.onload = function () { resolve(globalName ? window[globalName] : true); };
            s.onerror = function () { reject(new Error('Falha ao carregar ' + url)); };
            document.head.appendChild(s);
        });
    }

    var leitorPromessa = null;
    var avisoLentidao = false;

    /** Carrega o bundle do PaddleOCR uma única vez (modelos só quando usar). */
    function carregarLeitor() {
        if (window.SomaseLeitor) return Promise.resolve(window.SomaseLeitor);
        if (leitorPromessa) return leitorPromessa;
        leitorPromessa = loadScript(LEITOR.script, 'SomaseLeitor').then(function (L) {
            if (!L || !L.ler) throw new Error('Leitor não disponível');
            return L.iniciar().then(function () { return L; });
        }).catch(function (erro) {
            leitorPromessa = null;
            throw erro;
        });
        return leitorPromessa;
    }

    /** Pré-carrega quando o cartão aparece na tela (não no carregamento da página). */
    function preCarregarLeitor() {
        if (window.SomaseLeitor || leitorPromessa) return;
        carregarLeitor().catch(function () { /* segue com o Tesseract se falhar */ });
    }

    /** Guarda o tempo da leitura; acima de 12 s avisa que o aparelho é lento. */
    function registrarTempo(ms) {
        try {
            var anterior = parseFloat(window.localStorage.getItem('somase.leitor.ms') || '0');
            if (!anterior) window.localStorage.setItem('somase.leitor.ms', String(Math.round(ms)));
        } catch (e) { /* modo privado: ignora */ }
        if (ms > LEITOR.lentoMs) avisoLentidao = true;
        log('leitura em', Math.round(ms), 'ms');
    }

    function setStatus(text, pct) {
        statusBox.hidden = false;
        statusText.textContent = text;
        progress.style.width = Math.max(0, Math.min(100, pct || 0)) + '%';
    }

    function hideStatus() {
        window.setTimeout(function () { statusBox.hidden = true; }, 700);
    }

    function chip(text, type) {
        var span = document.createElement('span');
        span.className = 'doc-chip' + (type ? ' doc-chip-' + type : '');
        span.textContent = text;
        return span;
    }

    function clearResult() {
        resultBox.hidden = true;
        resultBox.innerHTML = '';
        var split = form && form.querySelector('[data-split-payments]');
        if (split) split.value = '';
    }

    function setField(name, value) {
        if (value === null || value === undefined || value === '') return false;
        var el = form.querySelector('[name="' + name + '"]');
        if (!el) return false;
        if (el.tagName === 'SELECT') {
            var option = el.querySelector('option[value="' + String(value) + '"]');
            if (!option) return false;
        }
        el.value = String(value);
        el.classList.add('field-applied');
        window.setTimeout(function () { el.classList.remove('field-applied'); }, 4000);
        return true;
    }

    var ORIGEM = {
        codigo: 'código',
        ia: 'IA',
        texto: 'texto',
        consulta: 'consulta CNPJ',
        padrao: 'padrão',
        documento: 'documento'
    };

    function applySuggestion(s) {
        setField('description', s.description);
        if (s.amount) setField('amount', Number(s.amount).toFixed(2));
        if (s.due_date) setField('due_date', s.due_date);
        if (s.transaction_date) setField('transaction_date', s.transaction_date);
        if (s.status) setField('status', s.status);
        if (s.payment_method) setField('payment_method', s.payment_method);
        if (s.category_id) setField('category_id', s.category_id);
        if (s.cost_center_id) setField('cost_center_id', s.cost_center_id);
        if (s.document_code) setField('document_code', s.document_code);
        // Sem centro de custo reconhecido, limpa o que estava selecionado:
        // lançar no imóvel errado é pior do que deixar em branco.
        if (!s.cost_center_id) setField('cost_center_id', '');

        if (s.due_date || s.payment_method || s.status || (s.payments && s.payments.length)) {
            var advanced = form.querySelector('details.advanced-options');
            if (advanced) advanced.open = true;
        }
    }

    function renderPayments(s) {
        if (!s.payments || s.payments.length < 2) return;
        var box = document.createElement('div');
        box.className = 'doc-payments';

        var titulo = document.createElement('p');
        titulo.className = 'doc-payments-title';
        titulo.textContent = s.payments.length + ' formas de pagamento encontradas (total R$ '
            + Number(s.payments_total || s.amount || 0).toFixed(2).replace('.', ',') + '):';
        box.appendChild(titulo);

        var lista = document.createElement('ul');
        lista.className = 'doc-payments-list';
        s.payments.forEach(function (p) {
            var li = document.createElement('li');
            li.textContent = (p.label || p.method) + ' — R$ ' + Number(p.amount).toFixed(2).replace('.', ',');
            lista.appendChild(li);
        });
        box.appendChild(lista);

        var opcoes = document.createElement('div');
        opcoes.className = 'doc-payments-modes';
        var nome = 'doc-split-' + Math.random().toString(36).slice(2, 8);
        [
            ['soma', 'Lançar 1 despesa de R$ ' + Number(s.payments_total || s.amount || 0).toFixed(2).replace('.', ',')],
            ['separado', 'Uma despesa por pagamento (' + s.payments.length + ')']
        ].forEach(function (par, indice) {
            var label = document.createElement('label');
            label.className = 'doc-payment-mode';
            var radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = nome;
            radio.value = par[0];
            radio.checked = indice === 0;
            radio.addEventListener('change', function () {
                var split = form && form.querySelector('[data-split-payments]');
                if (!split) return;
                split.value = par[0] === 'separado' ? JSON.stringify(s.payments) : '';
            });
            label.appendChild(radio);
            label.appendChild(document.createTextNode(' ' + par[1]));
            opcoes.appendChild(label);
        });
        box.appendChild(opcoes);
        resultBox.appendChild(box);
    }

    function renderResult(data) {
        var s = data.suggestion || {};
        var fontes = s.field_sources || {};
        resultBox.hidden = false;
        resultBox.innerHTML = '';

        resultBox.appendChild(chip(s.label || 'Documento lido', 'ok'));
        if (data.reader === 'ia') {
            resultBox.appendChild(chip(aiLabel + (data.ai_provider ? ' · ' + data.ai_provider : ''), 'ai'));
        } else {
            resultBox.appendChild(chip('Leitor padrão', ''));
        }
        if (s.ai && s.ai.confidence) {
            resultBox.appendChild(chip('Confiança ' + s.ai.confidence, s.ai.confidence === 'alta' ? 'ok' : 'warn'));
        }
        if (data.ocr_confidence && data.reader !== 'ia') {
            var pct = Math.round(Number(data.ocr_confidence) * 100);
            resultBox.appendChild(chip('OCR ' + pct + '%' + (data.ocr_lines ? ' · ' + data.ocr_lines + ' linhas' : ''),
                pct >= 80 ? 'ok' : 'warn'));
        }
        if (s.code_valid === false) resultBox.appendChild(chip('Dígito verificador não confere', 'warn'));
        if (s.duplicate) resultBox.appendChild(chip('Este código já foi lançado antes', 'warn'));

        if (s.amount) {
            resultBox.appendChild(chip('Valor R$ ' + Number(s.amount).toFixed(2).replace('.', ',')
                + (fontes.amount ? ' (' + (ORIGEM[fontes.amount] || fontes.amount) + ')' : '')));
        }
        if (s.transaction_date) {
            resultBox.appendChild(chip('Data ' + s.transaction_date.split('-').reverse().join('/')
                + (fontes.transaction_date ? ' (' + (ORIGEM[fontes.transaction_date] || fontes.transaction_date) + ')' : '')));
        }
        if (s.cnpj_formatted) {
            resultBox.appendChild(chip('CNPJ ' + s.cnpj_formatted
                + (fontes.cnpj ? ' (' + (ORIGEM[fontes.cnpj] || fontes.cnpj) + ')' : '')));
        }
        (s.details || []).forEach(function (d) { resultBox.appendChild(chip(d)); });
        (s.warnings || []).forEach(function (w) { resultBox.appendChild(chip(w, 'warn')); });
        if (s.payee) resultBox.appendChild(chip('Estabelecimento: ' + s.payee
            + (fontes.description ? ' (' + (ORIGEM[fontes.description] || fontes.description) + ')' : '')));
        if (s.category_name) resultBox.appendChild(chip('Categoria: ' + s.category_name
            + (fontes.category ? ' (' + (ORIGEM[fontes.category] || fontes.category) + ')' : ''), 'ok'));
        if (s.cost_center_name) resultBox.appendChild(chip('Centro de custo: ' + s.cost_center_name, 'ok'));

        renderPayments(s);

        if (data.reader === 'ia' && data.ai_notice) {
            var aviso = document.createElement('p');
            aviso.className = 'field-note doc-ai-notice';
            aviso.textContent = data.ai_notice;
            resultBox.appendChild(aviso);
        }
        if (data.reader !== 'ia' && data.ai_hint) {
            var dica = document.createElement('p');
            dica.className = 'field-note doc-ai-hint';
            dica.textContent = data.ai_hint;
            resultBox.appendChild(dica);
        }
        if (data.reader !== 'ia' && data.ai_reason && !(data.ai_reason === 'sem_provedor' && !aiEnabled)) {
            var motivos = {
                not_in_plan: 'Leitura com IA não incluída no seu plano.',
                quota_exhausted: 'Sua cota de leituras com IA deste mês acabou.',
                disabled: 'Leitura com IA desligada.',
                budget: 'Leitura com IA pausada pelo limite de gasto do mês.',
                erro: 'A IA não respondeu agora: usamos o leitor padrão.',
                sem_provedor: 'Nenhum provedor de IA configurado no sistema.'
            };
            resultBox.appendChild(chip(motivos[data.ai_reason] || 'Leitura com IA indisponível', 'warn'));
        }

        var nota = document.createElement('p');
        nota.className = 'field-note doc-result-note';
        nota.textContent = 'Confira os campos destacados antes de salvar.';
        resultBox.appendChild(nota);
    }

    function postForm(payload, file) {
        var fd = new FormData();
        if (file) fd.append('file', file, file.name || 'documento.jpg');
        fd.append('text', payload.text || '');
        if (payload.lines && payload.lines.length) {
            fd.append('lines', JSON.stringify(payload.lines.slice(0, 300)));
        }
        (payload.codes || []).forEach(function (c) { fd.append('codes[]', c); });
        if (payload.code) fd.append('code', payload.code);
        return fetch(readUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' },
            body: fd
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (json) {
                if (!r.ok || json.ok === false) {
                    throw new Error(json.error || 'Não foi possível interpretar o documento.');
                }
                return json;
            });
        });
    }

    function analyze(text, codes, file, lines) {
        setStatus(file ? 'Interpretando documento (leitor e IA)…' : 'Interpretando documento…', 92);
        return postForm({ text: text || '', codes: codes || [], lines: lines || [] }, file).then(function (data) {
            applySuggestion(data.suggestion || {});
            renderResult(data);
            if (avisoLentidao) {
                resultBox.hidden = false;
                resultBox.appendChild(chip('Seu aparelho é lento para ler fotos; envie em PDF quando possível.', 'warn'));
            }
            setStatus(data.reader === 'ia' ? 'Leitura com IA concluída.' : 'Leitura concluída.', 100);
            hideStatus();
            return data;
        });
    }

    /* ============================ IMAGEM / CANVAS ============================ */

    function loadImage(file) {
        // createImageBitmap respeita o EXIF (foto de celular deitada).
        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' })
                .catch(function () { return createImageBitmap(file); });
        }
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Imagem inválida.')); };
            img.src = url;
        });
    }

    function toCanvas(source, maxSide) {
        var w = source.width || source.naturalWidth;
        var h = source.height || source.naturalHeight;
        var escala = Math.min(1, (maxSide || 2400) / Math.max(w, h));
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * escala));
        canvas.height = Math.max(1, Math.round(h * escala));
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function recorte(canvas, de, ate) {
        var h = Math.round(canvas.height * (ate - de));
        var out = document.createElement('canvas');
        out.width = canvas.width;
        out.height = Math.max(1, h);
        out.getContext('2d').drawImage(canvas, 0, Math.round(canvas.height * de), canvas.width, h, 0, 0, canvas.width, h);
        return out;
    }

    function ampliar(canvas, fator) {
        var out = document.createElement('canvas');
        out.width = Math.round(canvas.width * fator);
        out.height = Math.round(canvas.height * fator);
        var ctx = out.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.drawImage(canvas, 0, 0, out.width, out.height);
        return out;
    }

    function emCinza(canvas, contraste, binarizar) {
        var out = document.createElement('canvas');
        out.width = canvas.width;
        out.height = canvas.height;
        var ctx = out.getContext('2d');
        ctx.drawImage(canvas, 0, 0);
        var dados = ctx.getImageData(0, 0, out.width, out.height);
        var px = dados.data;
        var c = typeof contraste === 'number' ? contraste : 1.35;
        var limiar = 165;
        for (var i = 0; i < px.length; i += 4) {
            var cinza = 0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2];
            cinza = Math.max(0, Math.min(255, (cinza - 128) * c + 128));
            if (binarizar) cinza = cinza > limiar ? 255 : 0;
            px[i] = px[i + 1] = px[i + 2] = cinza;
        }
        ctx.putImageData(dados, 0, 0);
        return out;
    }

    /* ============================== CÓDIGO DE BARRAS ========================= */

    function comBarcodeDetector(canvas) {
        if (!('BarcodeDetector' in window)) return Promise.resolve(null);
        var formatos = ['qr_code', 'itf', 'code_128', 'code_39', 'ean_13', 'data_matrix'];
        return Promise.resolve().then(function () {
            var detector;
            try {
                detector = new window.BarcodeDetector({ formats: formatos });
            } catch (e) {
                detector = new window.BarcodeDetector();
            }
            return detector.detect(canvas).then(function (codigos) {
                if (!codigos || !codigos.length) return null;
                log('BarcodeDetector encontrou', codigos[0].rawValue);
                return codigos[0].rawValue;
            });
        }).catch(function () { return null; });
    }

    /** zxing-wasm (WebAssembly): lê ITF e QR e aceita ImageData. */
    function comZXingWasm(canvas) {
        return carregarLeitor().then(function (L) {
            return L.codigos(canvas).then(function (lista) {
                if (!lista || !lista.length) return null;
                log('zxing-wasm decodificou', lista[0].format, lista[0].text);
                return lista[0].text;
            });
        }).catch(function (e) {
            log('zxing-wasm indisponível', e && e.message);
            return null;
        });
    }

    function decodeBarcode(canvas) {
        return comZXingWasm(canvas).then(function (codigo) {
            if (codigo) return codigo;
            return comBarcodeDetector(canvas);
        }).catch(function () { return null; });
    }

    /* ================================== OCR ================================= */

    /** Tesseract: reserva para navegador antigo, quando o PaddleOCR não carrega. */
    function ocrTesseract(canvas, basePct) {
        return loadScript(CDN.tesseract, 'Tesseract').then(function (Tesseract) {
            if (Tesseract.createWorker) {
                return Tesseract.createWorker('por').then(function (worker) {
                    var config = { tessedit_pageseg_mode: '4', preserve_interword_spaces: '1' };
                    var pronto = worker.setParameters ? worker.setParameters(config) : Promise.resolve();
                    return pronto.then(function () {
                        return worker.recognize(canvas, {}, {
                            text: true,
                            logger: function (m) {
                                if (m.status === 'recognizing text') {
                                    setStatus('Lendo o texto da imagem…', basePct + Math.round(m.progress * 35));
                                }
                            }
                        });
                    }).then(function (res) {
                        var texto = (res && res.data && res.data.text) ? res.data.text : '';
                        return worker.terminate().then(function () { return texto; }, function () { return texto; });
                    }, function (erro) {
                        return worker.terminate().then(function () { throw erro; }, function () { throw erro; });
                    });
                });
            }
            return Tesseract.recognize(canvas, 'por', {
                logger: function (m) {
                    if (m.status === 'recognizing text') {
                        setStatus('Lendo o texto da imagem…', basePct + Math.round(m.progress * 35));
                    }
                }
            }).then(function (res) { return (res && res.data && res.data.text) ? res.data.text : ''; });
        });
    }

    function textoUtil(texto) {
        return (texto || '').replace(/\s+/g, ' ').trim().length;
    }

    /**
     * OCR do leitor gratuito: PaddleOCR (PP-OCRv6 tiny) devolve as linhas em
     * ordem de leitura, com caixa e confiança. Se o texto vier curto, tenta
     * uma vez em tons de cinza; se o bundle não carregar, cai no Tesseract.
     */
    function ocrComTratamento(canvas, basePct) {
        setStatus('Preparando o leitor…', basePct);
        return carregarLeitor().then(function (L) {
            L.aoProgredir(function (texto, pct) {
                setStatus(texto, basePct + Math.round((pct || 0) * 0.3));
            });
            var inicio = performance.now();
            return L.ler(canvas).then(function (resultado) {
                if (textoUtil(resultado.text) >= 60) {
                    registrarTempo(performance.now() - inicio);
                    return resultado;
                }
                log('texto curto no original, tentando tons de cinza');
                setStatus('Lendo o texto (tons de cinza)…', basePct + 20);
                return L.ler(emCinza(canvas, 1.35, false)).then(function (segunda) {
                    registrarTempo(performance.now() - inicio);
                    return textoUtil(segunda.text) > textoUtil(resultado.text) ? segunda : resultado;
                }, function () { return resultado; });
            });
        }).catch(function (erro) {
            log('PaddleOCR falhou, usando Tesseract', erro && erro.message);
            setStatus('Lendo o texto (modo reserva)…', basePct);
            return ocrTesseract(canvas, basePct).then(function (texto) {
                return { text: texto || '', lines: [], confidence: null, reserva: true };
            }, function () {
                return { text: '', lines: [], confidence: null, reserva: true };
            });
        });
    }

    function ocrSpaceFallback(file) {
        if (!file || file.size > 1024 * 1024) return Promise.resolve('');
        var fd = new FormData();
        fd.append('file', file);
        return fetch('/lancamentos/ler-documento/ocr', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' },
            body: fd
        }).then(function (r) { return r.json(); }).then(function (j) { return j && j.ok ? (j.text || '') : ''; })
          .catch(function () { return ''; });
    }

    /** Versão do arquivo para a IA: até 2576 px, JPEG 0.85 (não reduz mais que isso). */
    function prepararParaIA(file, canvas) {
        if (!canvas || !canvas.toBlob) return Promise.resolve(file);
        return new Promise(function (resolve) {
            canvas.toBlob(function (blob) {
                if (!blob) return resolve(file);
                try {
                    resolve(new File([blob], (file.name || 'documento').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                } catch (e) {
                    resolve(blob);
                }
            }, 'image/jpeg', 0.85);
        });
    }

    /* ================================ FLUXOS ================================ */

    function handlePdf(file) {
        setStatus('Abrindo o PDF…', 12);
        return loadScript(CDN.pdf, 'pdfjsLib').catch(function () {
            // Reserva: CDN, se o arquivo local não estiver publicado.
            return loadScript(CDN.pdfCdn, 'pdfjsLib').then(function (pdfjsLib) {
                pdfjsLib.GlobalWorkerOptions.workerSrc = CDN.pdfWorkerCdn;
                return pdfjsLib;
            });
        }).then(function (pdfjsLib) {
            if (!pdfjsLib.GlobalWorkerOptions.workerSrc) {
                pdfjsLib.GlobalWorkerOptions.workerSrc = CDN.pdfWorker;
            }
            return file.arrayBuffer();
        }).then(function (buffer) {
            return window.pdfjsLib.getDocument({ data: buffer }).promise;
        }).then(function (pdf) {
            var paginas = Math.min(3, pdf.numPages);
            var textos = [];
            var cadeia = Promise.resolve();
            for (var i = 1; i <= paginas; i++) {
                (function (n) {
                    cadeia = cadeia.then(function () {
                        setStatus('Lendo texto da página ' + n + '…', 18 + n * 8);
                        return pdf.getPage(n).then(function (page) { return page.getTextContent(); })
                            .then(function (content) {
                                textos.push(content.items.map(function (it) { return it.str; }).join(' '));
                            });
                    });
                })(i);
            }
            return cadeia.then(function () { return pdf.getPage(1); }).then(function (page) {
                var viewport = page.getViewport({ scale: 2 });
                var canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                return page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise
                    .then(function () { return canvas; });
            }).then(function (canvas) {
                return { text: textos.join('\n').trim(), canvas: canvas };
            });
        }).then(function (r) {
            if (r.text.length >= 40) {
                // PDF com texto: a IA ainda ajuda em boleto escaneado; manda o arquivo.
                return analyze(r.text, [], aiEnabled ? file : null);
            }
            setStatus('Procurando código de barras…', 50);
            return decodeBarcode(r.canvas).then(function (code) {
                setStatus(code ? 'Código encontrado. Lendo o texto…' : 'Lendo o texto do PDF…', 60);
                return ocrComTratamento(r.canvas, 60).then(function (ocr) {
                    if (textoUtil(ocr.text) >= 20) return ocr;
                    return ocrSpaceFallback(file).then(function (texto) {
                        return { text: texto, lines: [], confidence: null };
                    });
                }).then(function (ocr) {
                    return analyze(ocr.text || r.text, code ? [code] : [], aiEnabled ? file : null, ocr.lines);
                });
            });
        });
    }

    function handleImage(file) {
        setStatus('Preparando a imagem…', 12);
        return loadImage(file).then(function (imagem) {
            var canvas = toCanvas(imagem, MAX_AI_SIDE);
            setStatus('Procurando código de barras…', 35);
            return decodeBarcode(canvas).then(function (code) {
                setStatus(code ? 'Código encontrado. Lendo o texto…' : 'Lendo o texto da imagem…', 50);
                return ocrComTratamento(canvas, 50).then(function (ocr) {
                    if (textoUtil(ocr.text) >= 20) return ocr;
                    return ocrSpaceFallback(file).then(function (texto) {
                        return { text: texto, lines: [], confidence: null };
                    });
                }).then(function (ocr) {
                    if (!aiEnabled) {
                        return analyze(ocr.text, code ? [code] : [], null, ocr.lines);
                    }
                    return prepararParaIA(file, canvas).then(function (arquivo) {
                        return analyze(ocr.text, code ? [code] : [], arquivo, ocr.lines);
                    });
                });
            });
        });
    }

    function handleFile(file) {
        if (busy || !file) return;
        if (file.size > maxMb * 1024 * 1024) {
            clearResult();
            resultBox.hidden = false;
            resultBox.appendChild(chip('Arquivo maior que ' + maxMb + ' MB.', 'warn'));
            return;
        }
        busy = true;
        pendingFile = file;
        clearResult();
        var isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
        setStatus('Lendo ' + file.name + '…', 6);
        var tarefa = isPdf ? handlePdf(file) : handleImage(file);
        tarefa.catch(function (e) {
            resultBox.hidden = false;
            resultBox.innerHTML = '';
            resultBox.appendChild(chip(e.message || 'Não foi possível ler o arquivo.', 'warn'));
            resultBox.appendChild(chip('Você ainda pode digitar o código de barras.', ''));
            setStatus('Leitura não concluída.', 100);
            hideStatus();
        }).then(function () {
            busy = false;
        });
    }

    /* ================================ EVENTOS =============================== */

    root.querySelector('[data-doc-pick]').addEventListener('click', function () { fileInput.click(); });
    root.querySelector('[data-doc-camera]').addEventListener('click', function () { cameraInput.click(); });
    fileInput.addEventListener('change', function () { handleFile(fileInput.files[0]); });
    cameraInput.addEventListener('change', function () { handleFile(cameraInput.files[0]); });

    drop.addEventListener('click', function () { fileInput.click(); });
    drop.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); }
    });
    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('doc-drop-over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('doc-drop-over'); });
    });
    drop.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) handleFile(e.dataTransfer.files[0]);
    });

    var toggle = root.querySelector('[data-doc-code-toggle]');
    if (toggle) {
        toggle.addEventListener('click', function () {
            codeBox.hidden = !codeBox.hidden;
            if (!codeBox.hidden) codeInput.focus();
        });
    }
    root.querySelector('[data-doc-code-send]').addEventListener('click', function () {
        var code = (codeInput.value || '').trim();
        var digitos = code.replace(/\D+/g, '');
        if (digitos.length < 44 && code.indexOf('http') !== 0) {
            clearResult();
            resultBox.hidden = false;
            resultBox.appendChild(chip('Informe 44, 47 ou 48 dígitos.', 'warn'));
            return;
        }
        clearResult();
        setStatus('Interpretando o código…', 70);
        analyze('', [code]).catch(function (e) {
            resultBox.hidden = false;
            resultBox.innerHTML = '';
            resultBox.appendChild(chip(e.message, 'warn'));
        }).then(function () { hideStatus(); });
    });

    // O arquivo lido também vira anexo do lançamento.
    if (form) {
        form.addEventListener('submit', function () {
            var attachment = form.querySelector('[name="attachment"]');
            if (!pendingFile || !attachment || (attachment.files && attachment.files.length)) return;
            try {
                var dt = new DataTransfer();
                dt.items.add(pendingFile);
                attachment.files = dt.files;
            } catch (e) { /* navegador antigo: segue sem anexo */ }
        });
    }

    // Pré-carrega os modelos quando o cartão aparece na tela.
    if ('IntersectionObserver' in window) {
        var observador = new IntersectionObserver(function (entradas) {
            entradas.forEach(function (entrada) {
                if (entrada.isIntersecting) {
                    preCarregarLeitor();
                    observador.disconnect();
                }
            });
        }, { rootMargin: '200px' });
        observador.observe(root);
    } else {
        root.addEventListener('pointerenter', preCarregarLeitor);
        root.addEventListener('touchstart', preCarregarLeitor, { passive: true });
    }

    // Selo de cota no topo do leitor.
    var selo = root.querySelector('[data-doc-ai-badge]');
    if (selo) {
        if (!aiEnabled) {
            selo.hidden = true;
        } else {
            selo.hidden = false;
            selo.textContent = aiLabel + (aiRemaining === null
                ? ' · sem limite'
                : ' · ' + aiRemaining + ' restante' + (aiRemaining === 1 ? '' : 's') + ' este mês');
        }
    }
})();
