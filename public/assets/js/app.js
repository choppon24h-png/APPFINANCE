/* ============================================================
   SOMASE — Controle Financeiro
   Interacoes globais, graficos SVG e helpers de login
   JavaScript puro, sem dependencias.
   ============================================================ */
(() => {
    'use strict';

    const ready = (callback) => document.readyState === 'loading'
        ? document.addEventListener('DOMContentLoaded', callback)
        : callback();

    const SVG_NS = 'http://www.w3.org/2000/svg';
    const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const brlShort = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 });
    const money = (value) => brl.format(Number(value) || 0);
    const moneyShort = (value) => {
        const number = Number(value) || 0;
        const abs = Math.abs(number);
        if (abs >= 1000000) return 'R$ ' + (number / 1000000).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' mi';
        if (abs >= 1000) return 'R$ ' + (number / 1000).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' mil';
        return brlShort.format(number);
    };
    const svgEl = (name, attrs = {}) => {
        const node = document.createElementNS(SVG_NS, name);
        Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, value));
        return node;
    };
    const parseData = (node, key, fallback) => {
        try {
            const parsed = JSON.parse(node.dataset[key] || '');
            return parsed ?? fallback;
        } catch (error) {
            return fallback;
        }
    };

    /* ---------- grafico de evolucao (barras + linha) ---------- */
    const renderEvolution = (wrap) => {
        const svg = wrap.querySelector('.chart-svg');
        if (!svg) return;
        const tooltip = wrap.querySelector('.chart-tooltip');
        const labels = parseData(wrap, 'labels', []);
        const income = parseData(wrap, 'income', []);
        const expense = parseData(wrap, 'expense', []);
        const result = parseData(wrap, 'result', []);
        if (!labels.length) return;

        const width = Math.max(280, wrap.clientWidth);
        const height = Math.max(180, wrap.clientHeight);
        const pad = { top: 14, right: 8, bottom: 26, left: width < 420 ? 38 : 52 };
        const plotW = Math.max(10, width - pad.left - pad.right);
        const plotH = Math.max(10, height - pad.top - pad.bottom);

        const values = [...income, ...expense, ...result, 0];
        const maxValue = Math.max(...values);
        const minValue = Math.min(...values);
        const top = maxValue > 0 ? maxValue * 1.12 : 10;
        const bottom = minValue < 0 ? minValue * 1.15 : 0;
        const span = top - bottom || 1;
        const y = (value) => pad.top + plotH - ((Number(value) - bottom) / span) * plotH;

        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('width', width);
        svg.setAttribute('height', height);
        svg.replaceChildren();

        const defs = svgEl('defs');
        const gradIncome = svgEl('linearGradient', { id: 'gradIncome', x1: '0', y1: '0', x2: '0', y2: '1' });
        gradIncome.append(svgEl('stop', { offset: '0%', 'stop-color': '#8fe03a' }), svgEl('stop', { offset: '100%', 'stop-color': '#2f9e2a' }));
        const gradExpense = svgEl('linearGradient', { id: 'gradExpense', x1: '0', y1: '0', x2: '0', y2: '1' });
        gradExpense.append(svgEl('stop', { offset: '0%', 'stop-color': '#ff8a9a' }), svgEl('stop', { offset: '100%', 'stop-color': '#e03b53' }));
        defs.append(gradIncome, gradExpense);
        svg.append(defs);

        const steps = 4;
        for (let step = 0; step <= steps; step++) {
            const value = bottom + (span * step) / steps;
            const lineY = y(value);
            svg.append(svgEl('line', {
                x1: pad.left, y1: lineY, x2: width - pad.right, y2: lineY,
                class: 'chart-grid-line', 'stroke-dasharray': step === 0 ? '0' : '3 5',
            }));
            const label = svgEl('text', {
                x: pad.left - 8, y: lineY + 3, 'text-anchor': 'end', class: 'chart-axis-label',
            });
            label.textContent = moneyShort(value);
            svg.append(label);
        }

        const band = plotW / labels.length;
        const barW = Math.max(3, Math.min(16, band * 0.3));
        const gap = Math.max(2, barW * 0.25);
        const labelStep = width < 420 ? Math.ceil(labels.length / 4) : (width < 640 ? Math.ceil(labels.length / 6) : Math.ceil(labels.length / 8));

        labels.forEach((label, index) => {
            const center = pad.left + band * index + band / 2;
            const incomeValue = Number(income[index]) || 0;
            const expenseValue = Number(expense[index]) || 0;

            const hover = svgEl('rect', {
                x: pad.left + band * index, y: pad.top, width: band, height: plotH,
                class: 'chart-hit', 'data-index': index, tabindex: '0', role: 'button',
                'aria-label': `${label}: receitas ${money(incomeValue)}, despesas ${money(expenseValue)}`,
            });
            svg.append(hover);

            svg.append(svgEl('rect', {
                x: center - barW - gap / 2,
                y: incomeValue >= 0 ? y(incomeValue) : y(0),
                width: barW,
                height: Math.max(1.5, Math.abs(y(incomeValue) - y(0))),
                rx: Math.min(3, barW / 2),
                class: 'chart-bar-income',
            }));
            svg.append(svgEl('rect', {
                x: center + gap / 2,
                y: expenseValue >= 0 ? y(expenseValue) : y(0),
                width: barW,
                height: Math.max(1.5, Math.abs(y(expenseValue) - y(0))),
                rx: Math.min(3, barW / 2),
                class: 'chart-bar-expense',
            }));

            if (labels.length <= 6 || index % labelStep === 0 || index === labels.length - 1) {
                const text = svgEl('text', {
                    x: center, y: height - 8, 'text-anchor': 'middle', class: 'chart-axis-label',
                });
                text.textContent = label;
                svg.append(text);
            }
        });

        const points = result.map((value, index) => ({
            x: pad.left + band * index + band / 2,
            y: y(Number(value) || 0),
        }));
        if (points.length > 1) {
            svg.append(svgEl('polyline', {
                points: points.map((point) => `${point.x},${point.y}`).join(' '),
                class: 'chart-line-result',
            }));
        }
        points.forEach((point) => {
            svg.append(svgEl('circle', { cx: point.x, cy: point.y, r: 2.6, class: 'chart-dot-result' }));
        });

        const showTooltip = (index) => {
            if (!tooltip) return;
            const incomeValue = Number(income[index]) || 0;
            const expenseValue = Number(expense[index]) || 0;
            const resultValue = Number(result[index]) || 0;
            tooltip.innerHTML = `
                <strong>${labels[index]}</strong>
                <span><em><i style="background:#43c13a"></i>Receitas</em><b>${money(incomeValue)}</b></span>
                <span><em><i style="background:#ff5d73"></i>Despesas</em><b>${money(expenseValue)}</b></span>
                <span><em><i style="background:#cfe2ff"></i>Resultado</em><b>${money(resultValue)}</b></span>`;
            tooltip.classList.add('is-visible');
            const center = pad.left + band * index + band / 2;
            const left = Math.min(Math.max(center, 86), width - 86);
            tooltip.style.left = `${left}px`;
            tooltip.style.top = `${Math.max(6, pad.top)}px`;
        };
        const hideTooltip = () => tooltip?.classList.remove('is-visible');

        svg.querySelectorAll('.chart-hit').forEach((hit) => {
            const index = Number(hit.dataset.index);
            hit.addEventListener('mouseenter', () => showTooltip(index));
            hit.addEventListener('focus', () => showTooltip(index));
            hit.addEventListener('mouseleave', hideTooltip);
            hit.addEventListener('blur', hideTooltip);
            hit.addEventListener('touchstart', () => showTooltip(index), { passive: true });
            hit.addEventListener('click', () => showTooltip(index));
        });
    };

    /* ---------- donut de despesas por categoria ---------- */
    const renderDonut = (wrap) => {
        const svg = wrap.querySelector('.donut-svg');
        const series = parseData(wrap, 'series', []);
        if (!svg || !series.length) return;
        const total = series.reduce((sum, item) => sum + (Number(item.value) || 0), 0);
        if (total <= 0) return;

        const radius = 46;
        const circumference = 2 * Math.PI * radius;
        const gap = 1.6;
        let offset = 0;
        svg.replaceChildren();

        series.forEach((item) => {
            const share = (Number(item.value) || 0) / total;
            const length = Math.max(0, share * circumference - gap);
            const segment = svgEl('circle', {
                cx: 60, cy: 60, r: radius,
                class: 'donut-seg',
                stroke: item.color,
                'stroke-dasharray': `${length} ${circumference - length}`,
                'stroke-dashoffset': -offset,
            });
            const title = svgEl('title');
            title.textContent = `${item.label}: ${money(item.value)} (${(share * 100).toFixed(0)}%)`;
            segment.append(title);
            svg.append(segment);
            offset += share * circumference;
        });
    };

    /* ---------- navegacao / sidebar ---------- */
    const initShell = () => {
        const shell = document.querySelector('.app-shell');
        if (!shell) return;
        const open = () => shell.classList.add('nav-open');
        const close = () => shell.classList.remove('nav-open');
        document.querySelectorAll('[data-nav-open]').forEach((button) => button.addEventListener('click', open));
        document.querySelectorAll('[data-nav-close]').forEach((button) => button.addEventListener('click', close));
        document.querySelectorAll('.nav-item').forEach((link) => link.addEventListener('click', close));
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });
    };

    /* ---------- menu de modalidades da conta ---------- */
    // Fecha o menu "+ Modalidade" ao clicar fora, apertar Escape ou escolher
    // uma opção, mantendo o comportamento nativo de <details>.
    const initModalityMenu = () => {
        const menus = document.querySelectorAll('.modality-add');
        if (!menus.length) return;
        const closeAll = (except) => {
            menus.forEach((menu) => { if (menu !== except) menu.removeAttribute('open'); });
        };
        document.addEventListener('click', (event) => {
            const inside = event.target.closest('.modality-add');
            closeAll(inside);
        });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeAll(); });
        menus.forEach((menu) => {
            menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => menu.removeAttribute('open')));
        });
    };

    /* ---------- menu de acoes da tabela (•••) ---------- */
    // A tabela tem rolagem horizontal (overflow), que recorta um popover
    // absoluto. Por isso o menu e posicionado com position: fixed a partir
    // do botao, ficando sempre visivel, e fecha ao rolar a pagina.
    const initRowMenus = () => {
        const menus = document.querySelectorAll('.action-menu');
        if (!menus.length) return;

        const popoverOf = (menu) => menu.querySelector('.action-popover');
        const place = (menu) => {
            const popover = popoverOf(menu);
            const trigger = menu.querySelector('summary');
            if (!popover || !trigger) return;
            const rect = trigger.getBoundingClientRect();
            popover.classList.add('is-floating');
            popover.style.visibility = 'hidden';
            const width = popover.offsetWidth;
            const height = popover.offsetHeight;
            const margin = 8;
            let left = Math.min(Math.max(margin, rect.right - width), window.innerWidth - width - margin);
            let top = rect.bottom + 6;
            if (top + height > window.innerHeight - margin) {
                top = Math.max(margin, rect.top - height - 6);
            }
            popover.style.left = `${left}px`;
            popover.style.top = `${top}px`;
            popover.style.visibility = '';
        };
        const reset = (menu) => {
            const popover = popoverOf(menu);
            if (!popover) return;
            popover.classList.remove('is-floating');
            popover.style.left = '';
            popover.style.top = '';
        };

        menus.forEach((menu) => {
            menu.addEventListener('toggle', () => {
                if (menu.open) {
                    menus.forEach((other) => { if (other !== menu) other.removeAttribute('open'); });
                    place(menu);
                } else {
                    reset(menu);
                }
            });
        });
        window.addEventListener('resize', () => menus.forEach((menu) => { if (menu.open) place(menu); }));
        // Reposiciona durante a rolagem (inclusive a suave e a inércia do toque)
        // e fecha apenas quando o botão sai da tela.
        let frame = 0;
        document.addEventListener('scroll', () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                menus.forEach((menu) => {
                    if (!menu.open) return;
                    const rect = menu.getBoundingClientRect();
                    if (rect.bottom < 0 || rect.top > window.innerHeight) {
                        menu.removeAttribute('open');
                        return;
                    }
                    place(menu);
                });
            });
        }, true);
    };

    /* ---------- formularios ---------- */
    /* ---------- selecao de lancamentos com soma ---------- */
    // Soma o que esta marcado: receitas entram positivas, despesas negativas
    // e transferencias ficam fora (movimentacao interna).
    const initTransactionSelection = () => {
        const table = document.querySelector('[data-selectable-table]');
        if (!table) return;
        const boxes = Array.from(table.querySelectorAll('[data-row-select]'));
        const all = table.querySelector('[data-select-all]');
        const bar = document.querySelector('[data-selection-bar]');
        if (!boxes.length || !bar) return;
        const countEl = bar.querySelector('[data-selection-count]');
        const totalEl = bar.querySelector('[data-selection-total]');
        const detailEl = bar.querySelector('[data-selection-detail]');
        const labelEl = bar.querySelector('[data-selection-label]');
        const clear = bar.querySelector('[data-selection-clear]');
        const invoiceLink = bar.querySelector('[data-selection-invoice]');
        const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

        const update = () => {
            const selected = boxes.filter((box) => box.checked);
            let receitas = 0;
            let despesas = 0;
            let transferencias = 0;
            selected.forEach((box) => {
                const valor = Number(box.dataset.amount) || 0;
                if (box.dataset.type === 'income') receitas += valor;
                else if (box.dataset.type === 'expense') despesas += valor;
                else transferencias += 1;
            });
            const total = receitas - despesas;
            if (countEl) countEl.textContent = String(selected.length);
            if (labelEl) labelEl.textContent = selected.length === 1 ? 'selecionado' : 'selecionados';
            if (totalEl) {
                totalEl.textContent = `${total < 0 ? '-' : ''}${money.format(Math.abs(total))}`;
                totalEl.classList.toggle('negative', total < 0);
                totalEl.classList.toggle('positive', total > 0);
            }
            if (detailEl) {
                const partes = [];
                if (receitas > 0) partes.push(`${money.format(receitas)} em receitas`);
                if (despesas > 0) partes.push(`${money.format(despesas)} em despesas`);
                if (transferencias > 0) partes.push(`${transferencias} ${transferencias === 1 ? 'transferência' : 'transferências'} fora da soma`);
                detailEl.textContent = partes.join(' · ');
            }
            // Selecionou só compras de um mesmo cartão? Oferece pagar a fatura.
            if (invoiceLink) {
                const cartoes = new Set(selected.filter((box) => box.dataset.card === '1').map((box) => box.dataset.account));
                const soCartao = selected.length > 0 && selected.every((box) => box.dataset.card === '1') && cartoes.size === 1;
                invoiceLink.hidden = !soCartao;
                if (soCartao) {
                    const conta = Array.from(cartoes)[0];
                    const ids = selected.map((box) => box.dataset.id).filter(Boolean);
                    invoiceLink.href = `/cartoes/${conta}/fatura` + (ids.length ? `?${ids.map((id) => `ids[]=${id}`).join('&')}` : '');
                }
            }
            bar.hidden = selected.length === 0;
            boxes.forEach((box) => box.closest('tr')?.classList.toggle('is-selected', box.checked));
            if (all) {
                all.checked = selected.length === boxes.length;
                all.indeterminate = selected.length > 0 && selected.length < boxes.length;
            }
        };

        boxes.forEach((box) => box.addEventListener('change', update));
        if (all) {
            all.addEventListener('change', () => {
                boxes.forEach((box) => { box.checked = all.checked; });
                update();
            });
        }
        if (clear) {
            clear.addEventListener('click', () => {
                boxes.forEach((box) => { box.checked = false; });
                update();
            });
        }
        update();
    };

    const initForms = () => {
        document.querySelectorAll('[data-dismiss]').forEach((button) => {
            button.addEventListener('click', () => button.closest('.flash')?.remove());
        });
        document.querySelectorAll('[data-confirm]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (!window.confirm(form.dataset.confirm || 'Confirmar esta ação?')) event.preventDefault();
            });
        });
        document.addEventListener('click', (event) => {
            document.querySelectorAll('.action-menu[open]').forEach((menu) => {
                if (!menu.contains(event.target)) menu.removeAttribute('open');
            });
        });

        const form = document.querySelector('[data-transaction-form]');
        if (form) {
            const typeInput = form.querySelector('[data-type-input]');
            const typeOptions = form.querySelectorAll('[data-type]');
            const categorySelect = form.querySelector('[data-category-select]');
            const statusSelect = form.querySelector('[data-status-select]');
            const statusOptions = {
                income: [['expected', 'Prevista'], ['received', 'Recebida'], ['late', 'Atrasada'], ['cancelled', 'Cancelada']],
                expense: [['pending', 'Pendente'], ['paid', 'Paga'], ['overdue', 'Vencida'], ['cancelled', 'Cancelada']],
            };
            // Novo lançamento nasce em aberto: pendente (despesa) ou prevista
            // (receita). O usuario pode trocar para Paga/Recebida no proprio
            // formulario; a lista continua com o Pagar/Receber.
            const statusPadrao = { income: 'expected', expense: 'pending' };
            const applyType = (type) => {
                if (!typeInput) return;
                typeInput.value = type;
                typeOptions.forEach((option) => option.classList.toggle('active', option.dataset.type === type));
                form.classList.toggle('is-income', type === 'income');
                const saveButton = form.querySelector('[data-save-button]');
                if (saveButton) {
                    const editing = saveButton.dataset.editing === '1';
                    saveButton.textContent = editing
                        ? 'Salvar alterações'
                        : (type === 'income' ? 'Salvar receita' : 'Salvar despesa');
                }
                categorySelect?.querySelectorAll('option[data-category-type]').forEach((option) => {
                    option.hidden = option.dataset.categoryType !== type;
                    if (option.hidden && option.selected) categorySelect.value = '';
                });
                if (statusSelect) {
                    const current = statusSelect.value;
                    statusSelect.innerHTML = '';
                    const opcoes = statusOptions[type] || [];
                    const mantemAtual = opcoes.some(([value]) => value === current);
                    opcoes.forEach(([value, label]) => {
                        const option = new Option(label, value);
                        option.selected = mantemAtual ? value === current : value === statusPadrao[type];
                        statusSelect.add(option);
                    });
                }
                // O status agora e sempre um <select> (tambem no cadastro novo):
                // trocar o tipo reconstroi as opcoes e, se o status atual nao
                // existir no novo tipo, volta ao padrao em aberto.
            };
            typeOptions.forEach((option) => option.addEventListener('click', () => applyType(option.dataset.type)));
            applyType(typeInput?.value || 'expense');

            // Conta do tipo cartão de crédito: já sugere a forma "Cartão de
            // crédito" quando o campo ainda está sem escolha.
            const accountSelect = form.querySelector('[data-account-select]');
            const paymentSelect = form.querySelector('select[name="payment_method"]');
            if (accountSelect && paymentSelect) {
                accountSelect.addEventListener('change', () => {
                    const option = accountSelect.options[accountSelect.selectedIndex];
                    if (option?.dataset.card === '1' && paymentSelect.value === '') {
                        paymentSelect.value = 'cartao_credito';
                    }
                });
            }
        }
    };

    /* ---------- mostrar/ocultar senha (qualquer tela) ---------- */
    // Delegacao de evento: cobre login, cadastro, confirmação de senha e
    // qualquer campo futuro com o atributo data-toggle-password.
    const initPasswordToggles = () => {
        document.addEventListener('click', (event) => {
            const toggle = event.target.closest('[data-toggle-password]');
            if (!toggle) return;
            event.preventDefault();

            const alvoId = toggle.getAttribute('aria-controls');
            const campo = toggle.closest('.field');
            const input = (alvoId && document.getElementById(alvoId))
                || campo?.querySelector('input')
                || toggle.closest('form')?.querySelector('input[type="password"], input[data-password-visible="true"]');
            if (!input) return;

            const visivel = input.type === 'text';
            input.type = visivel ? 'password' : 'text';
            input.dataset.passwordVisible = visivel ? 'false' : 'true';

            const rotulo = visivel ? 'mostrar' : 'ocultar';
            toggle.textContent = rotulo;
            toggle.setAttribute('aria-pressed', String(!visivel));
            toggle.setAttribute('aria-label', rotulo + ' senha');
            toggle.classList.toggle('is-visible', !visivel);

            // Mantem o cursor no fim do texto ao alternar a visibilidade
            try {
                const fim = input.value.length;
                input.focus({ preventScroll: true });
                input.setSelectionRange(fim, fim);
            } catch (error) {
                input.focus({ preventScroll: true });
            }
        });
    };

    /* ---------- login ---------- */
    const initLogin = () => {
        const form = document.querySelector('[data-login-form]');
        if (!form) return;

        const email = form.querySelector('#login-email');
        const remember = form.querySelector('[data-remember-email]');
        const storageKey = 'somase_email';
        try {
            const saved = window.localStorage.getItem(storageKey);
            if (saved && email && !email.value) {
                email.value = saved;
                if (remember) remember.checked = true;
            }
        } catch (error) { /* armazenamento indisponivel */ }

        form.addEventListener('submit', () => {
            try {
                if (remember?.checked && email?.value) window.localStorage.setItem(storageKey, email.value);
                else window.localStorage.removeItem(storageKey);
            } catch (error) { /* ignora */ }
            const submit = form.querySelector('[type="submit"]');
            if (submit) {
                submit.classList.add('is-loading');
                submit.disabled = true;
                submit.textContent = 'Entrando...';
            }
        });
    };


    /* ---------- data digitada no teclado (dd/mm/aaaa) ---------- */
    // O usuário digita só números e as barras entram sozinhas. Aceita colar
    // 05031990, 05/03/1990 ou 05-03-1990. Serve para qualquer campo com
    // data-date-mask (data de nascimento no cadastro e no completar perfil).
    const initDateMasks = () => {
        const mascara = (digitos) => {
            const d = digitos.slice(0, 8);
            if (d.length <= 2) return d;
            if (d.length <= 4) return d.slice(0, 2) + '/' + d.slice(2);
            return d.slice(0, 2) + '/' + d.slice(2, 4) + '/' + d.slice(4);
        };

        document.querySelectorAll('[data-date-mask]').forEach((input) => {
            if (input.dataset.maskReady === '1') return;
            input.dataset.maskReady = '1';

            const formatar = () => {
                const anterior = input.value;
                const digitos = anterior.replace(/\D/g, '');
                const novo = mascara(digitos);
                if (novo === anterior) return;
                input.value = novo;
                // digitação sempre acrescenta no fim: cursor acompanha o texto
                if (typeof input.setSelectionRange === 'function') {
                    input.setSelectionRange(novo.length, novo.length);
                }
            };

            input.addEventListener('input', formatar);
            input.addEventListener('paste', () => setTimeout(formatar, 0));
            input.addEventListener('blur', () => {
                const digitos = input.value.replace(/\D/g, '');
                // dd/mm/aa digitado com dois dígitos de ano vira 19xx (ou 20xx)
                if (digitos.length === 6) {
                    const ano = Number(digitos.slice(4));
                    const seculo = ano > 30 ? '19' : '20';
                    input.value = mascara(digitos.slice(0, 4) + seculo + digitos.slice(4));
                }
                if (digitos.length > 0 && digitos.length < 8 && digitos.length !== 6) {
                    input.value = mascara(digitos);
                }
            });
            formatar();
        });
    };

    /* ---------- cadastro: validação e força da senha ---------- */
    const initRegister = () => {
        const form = document.querySelector('[data-register-form]');
        if (!form) return;

        const name = form.querySelector('#reg-name');
        const email = form.querySelector('#reg-email');
        const birth = form.querySelector('#reg-birth');
        const pass = form.querySelector('#reg-password');
        const confirm = form.querySelector('#reg-password-confirm');
        const strength = form.querySelector('[data-strength]');
        const strengthLabel = strength?.querySelector('.strength-label');
        const minAge = Number(form.dataset.minAge || 18);

        const setError = (input, message) => {
            if (!input) return;
            const field = input.closest('.field');
            const small = field?.querySelector('small');
            if (!field || !small) return;
            field.classList.toggle('has-error', Boolean(message));
            small.textContent = message || small.dataset.hint || '';
            small.className = message ? 'field-error' : 'field-hint';
        };

        // guarda as dicas originais para restaurar
        form.querySelectorAll('.field > small').forEach((small) => {
            small.dataset.hint = small.textContent.trim();
        });

        // Aceita o que o usuário digitou (dd/mm/aaaa) e também aaaa-mm-dd.
        const paraISO = (valor) => {
            const texto = String(valor || '').trim();
            const br = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(texto);
            if (br) return `${br[3]}-${br[2]}-${br[1]}`;
            if (/^\d{4}-\d{2}-\d{2}$/.test(texto)) return texto;
            return null;
        };

        const idade = (valor) => {
            const iso = paraISO(valor);
            if (!iso) return null;
            const nasc = new Date(iso + 'T00:00:00');
            if (Number.isNaN(nasc.getTime())) return null;
            const hoje = new Date();
            let anos = hoje.getFullYear() - nasc.getFullYear();
            const m = hoje.getMonth() - nasc.getMonth();
            if (m < 0 || (m === 0 && hoje.getDate() < nasc.getDate())) anos--;
            return anos;
        };

        const checarNome = () => {
            const valor = (name.value || '').replace(/\s+/g, ' ').trim();
            if (valor.length < 3) return 'Informe seu nome completo.';
            if (valor.length > 120) return 'O nome deve ter até 120 caracteres.';
            if (valor.split(' ').length < 2) return 'Informe nome e sobrenome.';
            if (!/^[\p{L}\s'’\-]+$/u.test(valor)) return 'Use apenas letras, espaços, hífen e apóstrofo.';
            return '';
        };

        const checarEmail = () => {
            const valor = (email.value || '').trim().toLowerCase();
            if (!valor) return 'Informe seu e-mail.';
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor)) return 'Informe um e-mail válido.';
            return '';
        };

        const checarNascimento = () => {
            if (!birth.value) return 'Informe sua data de nascimento.';
            const anos = idade(birth.value);
            if (anos === null) return 'Digite a data no formato dd/mm/aaaa.';
            if (anos < 0) return 'A data não pode estar no futuro.';
            if (Number(paraISO(birth.value).slice(0, 4)) < 1900) return 'Informe um ano a partir de 1900.';
            if (anos < minAge) return `É necessário ter pelo menos ${minAge} anos.`;
            return '';
        };

        const forca = (valor) => {
            let pontos = 0;
            if (valor.length >= 8) pontos++;
            if (/[A-Z]/.test(valor) && /[a-z]/.test(valor)) pontos++;
            if (/\d/.test(valor)) pontos++;
            if (/[^A-Za-z0-9]/.test(valor)) pontos++;
            if (valor.length >= 12 && pontos === 4) pontos = 4;
            return Math.min(4, pontos);
        };

        const rotulos = ['Muito fraca', 'Fraca', 'Média', 'Boa', 'Forte'];

        const atualizarForca = () => {
            if (!strength || !pass) return;
            const valor = pass.value || '';
            strength.hidden = valor.length === 0;
            const nivel = forca(valor);
            strength.dataset.score = String(nivel);
            if (strengthLabel) strengthLabel.textContent = valor ? rotulos[nivel] : 'Força da senha';
        };

        const checarSenha = () => {
            const valor = pass.value || '';
            if (valor.length < 8) return 'A senha deve ter pelo menos 8 caracteres.';
            if (!/[A-Z]/.test(valor)) return 'Inclua pelo menos uma letra maiúscula.';
            if (!/[a-z]/.test(valor)) return 'Inclua pelo menos uma letra minúscula.';
            if (!/\d/.test(valor)) return 'Inclua pelo menos um número.';
            if (!/[^A-Za-z0-9]/.test(valor)) return 'Inclua pelo menos um símbolo.';
            return '';
        };

        const checarConfirmacao = () => {
            if (!confirm.value) return 'Confirme a senha.';
            if (confirm.value !== pass.value) return 'As senhas não conferem.';
            return '';
        };

        const validadores = [
            [name, checarNome],
            [email, checarEmail],
            [birth, checarNascimento],
            [pass, checarSenha],
            [confirm, checarConfirmacao],
        ];

        validadores.forEach(([input, fn]) => {
            if (!input) return;
            input.addEventListener('blur', () => setError(input, fn()));
            input.addEventListener('input', () => {
                if (input.closest('.field')?.classList.contains('has-error')) {
                    setError(input, fn());
                }
                if (input === pass) {
                    atualizarForca();
                    if (confirm.value) setError(confirm, checarConfirmacao());
                }
            });
        });

        form.addEventListener('submit', (event) => {
            let primeiro = null;
            validadores.forEach(([input, fn]) => {
                const erro = fn();
                setError(input, erro);
                if (erro && !primeiro) primeiro = input;
            });

            const termos = form.querySelector('input[name="terms"]');
            if (termos && !termos.checked) {
                if (!primeiro) primeiro = termos;
            }

            if (primeiro) {
                event.preventDefault();
                primeiro.focus();
            }
        });
    };


    /* ---------- valores em dinheiro: máscara de centavos ---------- */
    /*
     * Todo campo com data-money funciona como caixa eletrônico: o usuário
     * digita só números e o valor entra pela direita, em centavos.
     *   1 -> 0,01 · 1500 -> 15,00 · 150000 -> 1.500,00
     * O ponto separa milhar e a vírgula separa os centavos. Ao focar, o campo
     * seleciona tudo (digitar já substitui o valor anterior).
     */
    const initMoneyInputs = () => {
        const formatar = (digitos) => {
            const numero = Number(digitos || '0') / 100;
            return numero.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        const digitosDe = (valor) => {
            const texto = String(valor || '').replace(/[^\d,.]/g, '');
            if (texto === '') return '';
            // "1.234,56" (pt-BR) ou "1234.56" (formato do banco)
            if (texto.includes(',')) {
                return texto.replace(/\./g, '').replace(',', '').replace(/\D/g, '');
            }
            const partes = texto.split('.');
            if (partes.length === 2 && partes[1].length <= 2) {
                return (partes[0] + partes[1]).replace(/\D/g, '');
            }
            return texto.replace(/\D/g, '');
        };

        document.querySelectorAll('[data-money]').forEach((input) => {
            if (input.dataset.moneyReady === '1') return;
            input.dataset.moneyReady = '1';

            const inicio = input.dataset.moneyStart || '';
            const digitos = digitosDe(input.value);
            input.value = digitos === '' ? (inicio === '0,00' ? '' : inicio) : formatar(digitos);
            input.setAttribute('inputmode', 'decimal');
            input.setAttribute('autocomplete', 'off');

            input.addEventListener('focus', () => {
                // seleciona tudo: a primeira tecla substitui o valor antigo
                requestAnimationFrame(() => {
                    if (typeof input.select === 'function') input.select();
                });
            });

            input.addEventListener('input', () => {
                const apenas = input.value.replace(/\D/g, '').slice(0, 13);
                input.value = apenas === '' ? '' : formatar(apenas);
            });

            input.addEventListener('blur', () => {
                if (input.value.trim() === '' && inicio !== '') {
                    input.value = inicio;
                }
            });
        });
    };
    /* ---------- mascara decimal (percentual e valores sem centavos) ----------
       Diferente de data-money, NAO desloca centavos: "10" continua 10 (10%),
       "10,5" vira 10,5 e "1.234,56" vira 1234,56. Usada no rendimento
       esperado e no teto de alerta do patrimonio. */
    const initDecimalInputs = () => {
        const normalizar = (valor) => {
            const texto = String(valor || '').trim().replace(/\./g, ',').replace(/[^\d,]/g, '');
            if (texto === '') return '';
            const partes = texto.split(',');
            let inteiro = partes.shift().replace(/^0+(?=\d)/, '').slice(0, 12);
            if (texto.startsWith(',')) inteiro = '0';
            const decimal = partes.join('').slice(0, 2);
            return texto.includes(',') ? inteiro + ',' + decimal : inteiro;
        };

        document.querySelectorAll('[data-decimal]').forEach((input) => {
            if (input.dataset.decimalReady === '1') return;
            input.dataset.decimalReady = '1';
            input.setAttribute('inputmode', 'decimal');
            input.setAttribute('autocomplete', 'off');

            const inicial = normalizar(input.value);
            if (inicial !== '' && inicial !== input.value) input.value = inicial;

            input.addEventListener('input', () => {
                const antes = input.value;
                const cursor = input.selectionStart || 0;
                const depois = normalizar(antes);
                if (depois !== antes) {
                    input.value = depois;
                    const posicao = Math.max(0, cursor + (depois.length - antes.length));
                    try { input.setSelectionRange(posicao, posicao); } catch (error) { /* sem selecao */ }
                }
            });

            input.addEventListener('blur', () => {
                input.value = normalizar(input.value).replace(/,$/, '');
            });
        });
    };
    /* ---------- caixa do texto (0016) ----------
       MAIUSCULAS e o padrao; o usuario pode escolher minusculas em
       Meus dados -> Configuracoes e personalize. O servidor normaliza de
       novo ao gravar, entao isto e so conforto na digitacao. */
    const initTextCase = () => {
        // Só no app autenticado: as telas públicas (login, cadastro, termos)
        // não têm a preferência e não devem alterar o que a pessoa digita.
        if (!document.body.dataset.textCase) return;
        const preferencia = document.body.dataset.textCase.toLowerCase() === 'lower' ? 'lower' : 'upper';
        const seletor = 'input[type="text"], input:not([type]), textarea';
        const ignorar = (campo) => campo.closest('[data-no-case]')
            || campo.hasAttribute('data-no-case')
            || campo.hasAttribute('data-money')
            || campo.hasAttribute('data-decimal')
            || ['email', 'password', 'search', 'url', 'tel', 'number', 'date', 'time', 'datetime-local', 'hidden']
                .includes((campo.getAttribute('type') || 'text').toLowerCase())
            || /(^|_)(email|senha|password|search|busca|url|site|login)($|_)/i.test(campo.name || '');
        const transformar = (campo) => {
            if (ignorar(campo)) return;
            const antes = campo.value;
            const depois = preferencia === 'lower' ? antes.toLocaleLowerCase('pt-BR') : antes.toLocaleUpperCase('pt-BR');
            if (depois === antes) return;
            const inicio = campo.selectionStart;
            const fim = campo.selectionEnd;
            campo.value = depois;
            if (inicio !== null && campo === document.activeElement) {
                try { campo.setSelectionRange(inicio, fim); } catch (error) { /* textarea sem selecao */ }
            }
        };
        const preparar = (campo) => {
            if (campo.dataset.textCaseReady === '1') return;
            campo.dataset.textCaseReady = '1';
            campo.addEventListener('input', () => transformar(campo));
            campo.addEventListener('blur', () => transformar(campo));
            // Valores vindos do banco (edicao) tambem seguem a preferencia
            if (campo.value) transformar(campo);
        };

        document.querySelectorAll(seletor).forEach(preparar);

        // Campos criados depois (linhas de importacao, formularios dinamicos)
        document.addEventListener('input', (evento) => {
            const campo = evento.target;
            if (campo && campo.matches && campo.matches(seletor)) preparar(campo);
        });
    };

    /* ---------- conta de investimento: moeda, corretora e cotação ---------- */
    const initCurrencyFields = () => {
        const select = document.querySelector('[data-currency-select]');
        if (!select) return;

        const simbolos = { BRL: 'R$', USD: 'US$', EUR: '€', CRYPTO: '₿' };
        const nomes = { BRL: 'Real (R$)', USD: 'Dólar americano (US$)', EUR: 'Euro (€)', CRYPTO: 'Cripto' };
        const campoAtivo = document.querySelector('[data-asset-field]');
        const blocoCotacao = document.querySelector('[data-live-quote-field]');
        const campoCotacao = blocoCotacao ? blocoCotacao.querySelector('input[type="checkbox"]') : null;
        const prefixo = document.querySelector('[data-currency-prefix]');
        const rotuloSaldo = document.querySelector('[data-balance-currency]');
        const dicaSaldo = document.querySelector('[data-balance-hint]');
        const linhaCotacao = document.querySelector('[data-quote-line]');
        const obrigatorio = document.querySelector('[data-asset-optional]');
        const ativo = document.querySelector('[data-asset-symbol]');
        const corretora = document.querySelector('[data-broker-input]');
        const exterior = document.querySelector('[data-foreign-check]');

        const corretorasFora = ['nomad', 'avenue', 'charles schwab', 'interactive brokers', 'fidelity',
            'vanguard', 'td ameritrade', 'e*trade', 'wise', 'revolut', 'etoro', 'degiro', 'trading 212', 'xtb'];

        const atualizar = () => {
            const moeda = select.value;
            const estrangeira = moeda !== 'BRL';
            if (campoAtivo) campoAtivo.hidden = !estrangeira && select.value !== 'BRL';
            if (blocoCotacao) blocoCotacao.hidden = !estrangeira;
            if (prefixo) prefixo.textContent = simbolos[moeda] || 'R$';
            if (rotuloSaldo) {
                rotuloSaldo.textContent = estrangeira
                    ? '(' + (moeda === 'CRYPTO' ? (ativo && ativo.value ? ativo.value.toUpperCase() : 'cripto') : moeda) + ')'
                    : '';
            }
            if (dicaSaldo) {
                dicaSaldo.textContent = estrangeira
                    ? 'Digite o valor na moeda da conta; o sistema converte para real ao salvar.'
                    : 'Digite só os números: 150000 vira 1.500,00.';
            }
            if (obrigatorio) obrigatorio.textContent = moeda === 'CRYPTO' ? 'obrigatório' : 'opcional';
            if (ativo) ativo.placeholder = moeda === 'CRYPTO' ? 'BTC, ETH, SOL…' : 'PETR4, IVVB11…';
            if (campoCotacao && estrangeira && !campoCotacao.dataset.touched) {
                // Marcar a moeda estrangeira já liga o acompanhamento; o usuário
                // pode desmarcar e a escolha dele passa a valer.
                campoCotacao.checked = true;
            }
            if (linhaCotacao) {
                linhaCotacao.textContent = estrangeira
                    ? 'Buscando a cotação de ' + (nomes[moeda] || moeda) + '…'
                    : 'Em real não há conversão: o valor digitado é o valor contábil.';
            }
            if (estrangeira) mostrarCotacao(moeda, ativo ? ativo.value : '');
        };

        const mostrarCotacao = (moeda, simbolo) => {
            if (!linhaCotacao) return;
            fetch('/api/cotacoes', { headers: { Accept: 'application/json' } })
                .then((r) => r.json())
                .then((dados) => {
                    let taxa = null;
                    if (moeda === 'CRYPTO') {
                        const cripto = (simbolo || 'BTC').toUpperCase();
                        taxa = dados.crypto && dados.crypto[cripto] ? dados.crypto[cripto].rate : null;
                    } else {
                        taxa = dados.currencies && dados.currencies[moeda] ? dados.currencies[moeda].rate : null;
                    }
                    if (!taxa) {
                        linhaCotacao.textContent = 'Sem cotação agora: o valor será convertido na próxima atualização.';
                        return;
                    }
                    const valor = Number(taxa).toLocaleString('pt-BR', {
                        minimumFractionDigits: Number(taxa) < 1 ? 6 : 4,
                        maximumFractionDigits: Number(taxa) < 1 ? 6 : 4,
                    });
                    linhaCotacao.textContent = 'Cotação agora: R$ ' + valor
                        + (dados.updated_at ? ' · atualizada em ' + dados.updated_at : '');
                })
                .catch(() => {
                    linhaCotacao.textContent = 'Cotação indisponível agora; o sistema usa a última cotação salva.';
                });
        };

        if (campoCotacao) {
            campoCotacao.addEventListener('change', () => { campoCotacao.dataset.touched = '1'; });
        }
        select.addEventListener('change', atualizar);
        if (ativo) {
            ativo.addEventListener('change', atualizar);
            ativo.addEventListener('blur', atualizar);
        }
        if (corretora && exterior) {
            corretora.addEventListener('change', () => {
                const nome = corretora.value.trim().toLowerCase();
                if (corretorasFora.includes(nome)) {
                    exterior.checked = true;
                    if (select.value === 'BRL') {
                        select.value = 'USD';
                        atualizar();
                    }
                }
            });
        }

        /* autocomplete do código do ativo */
        if (ativo) {
            const lista = document.querySelector('[data-asset-suggestions]');
            let timer = 0;
            const fechar = () => { if (lista) { lista.hidden = true; lista.innerHTML = ''; } };
            ativo.addEventListener('input', () => {
                if (!lista) return;
                clearTimeout(timer);
                const termo = ativo.value.trim();
                if (termo.length < 1) { fechar(); return; }
                timer = setTimeout(() => {
                    fetch('/api/investimentos?q=' + encodeURIComponent(termo), { headers: { Accept: 'application/json' } })
                        .then((r) => r.json())
                        .then((dados) => {
                            const itens = (dados.items || []).slice(0, 8);
                            if (!itens.length) { fechar(); return; }
                            lista.innerHTML = itens.map((item) =>
                                '<li><button type="button" data-symbol="' + item.symbol + '">'
                                + '<strong>' + item.symbol + '</strong><span>' + item.name + '</span>'
                                + '<em>' + (item.market === 'crypto' ? 'Cripto' : item.market === 'b3' ? 'B3' : 'Renda fixa') + '</em>'
                                + '</button></li>'
                            ).join('');
                            lista.hidden = false;
                        })
                        .catch(fechar);
                }, 220);
            });
            if (lista) {
                lista.addEventListener('click', (event) => {
                    const botao = event.target.closest('[data-symbol]');
                    if (!botao) return;
                    ativo.value = botao.dataset.symbol;
                    fechar();
                    atualizar();
                });
            }
            document.addEventListener('click', (event) => {
                if (lista && !lista.contains(event.target) && event.target !== ativo) fechar();
            });
        }

        /* botão para puxar o catálogo das APIs (B3 + cripto) */
        const sincronizar = document.querySelector('[data-catalog-sync]');
        if (sincronizar) {
            sincronizar.addEventListener('click', () => {
                sincronizar.disabled = true;
                sincronizar.textContent = 'Atualizando catálogo…';
                const form = document.createElement('form');
                form.method = 'post';
                form.action = '/investimentos/catalogo/sincronizar';
                const csrf = document.querySelector('input[name="_csrf_token"]');
                if (csrf) {
                    const campo = document.createElement('input');
                    campo.type = 'hidden';
                    campo.name = '_csrf_token';
                    campo.value = csrf.value;
                    form.appendChild(campo);
                }
                const destino = document.createElement('input');
                destino.type = 'hidden';
                destino.name = 'redirect';
                destino.value = window.location.pathname + window.location.search;
                form.appendChild(destino);
                document.body.appendChild(form);
                form.submit();
            });
        }

        atualizar();
    };

    /* ---------- sino de notificações + menu do usuário (topo) ---------- */
    const initTopbarPanels = () => {
        const raizes = document.querySelectorAll('[data-notif-root], [data-user-root], [data-quick-root]');
        if (!raizes.length) return;

        const fecharTodos = (exceto) => {
            raizes.forEach((raiz) => {
                if (raiz === exceto) return;
                const painel = raiz.querySelector('[data-notif-panel], [data-user-panel], [data-quick-panel]');
                const botao = raiz.querySelector('[data-notif-toggle], [data-user-toggle], [data-quick-toggle]');
                if (painel) painel.hidden = true;
                if (botao) botao.setAttribute('aria-expanded', 'false');
                raiz.classList.remove('is-open');
            });
        };

        const alternar = (raiz, painel, botao) => {
            const abrir = painel.hidden;
            fecharTodos(raiz);
            painel.hidden = !abrir;
            botao.setAttribute('aria-expanded', abrir ? 'true' : 'false');
            raiz.classList.toggle('is-open', abrir);
            return abrir;
        };

        /* ----- sino ----- */
        const notifRoot = document.querySelector('[data-notif-root]');
        const notifPainel = notifRoot && notifRoot.querySelector('[data-notif-panel]');
        const notifBotao = notifRoot && notifRoot.querySelector('[data-notif-toggle]');
        const notifLista = notifRoot && notifRoot.querySelector('[data-notif-list]');
        const notifContador = notifRoot && notifRoot.querySelector('[data-notif-count]');

        const pintarContador = (total) => {
            if (!notifContador) return;
            const numero = Number(total) || 0;
            notifContador.textContent = numero > 99 ? '99+' : String(numero);
            notifContador.classList.toggle('is-empty', numero <= 0);
        };

        const itemHtml = (item) => {
            const nivel = ['info', 'success', 'warning', 'critical', 'danger'].indexOf(item.level) >= 0 ? item.level : 'info';
            const url = item.url || '/notificacoes';
            const ler = (valor) => String(valor == null ? '' : valor)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            return '<a class="notif-item level-' + nivel + (item.read ? ' is-read' : '') + '"'
                + ' href="' + ler(url) + '" data-notif-id="' + Number(item.id) + '">'
                + '<span class="notif-dot" aria-hidden="true"></span>'
                + '<span class="notif-text"><strong>' + ler(item.title) + '</strong>'
                + '<small>' + ler(item.message) + '</small>'
                + '<em>' + ler(item.when) + '</em></span></a>';
        };

        let csrf = '';
        const carregar = () => {
            if (!notifLista) return;
            fetch('/api/notificacoes', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((resposta) => resposta.ok ? resposta.json() : null)
                .then((dados) => {
                    if (!dados) return;
                    if (dados.csrf) csrf = dados.csrf;
                    pintarContador(dados.unread);
                    const itens = dados.items || [];
                    notifLista.innerHTML = itens.length
                        ? itens.map(itemHtml).join('')
                        : '<p class="notif-empty">Tudo em ordem por aqui. Os avisos de vencimento, dólar e investimentos aparecem neste espaço.</p>';
                })
                .catch(() => {});
        };

        const marcar = (id) => {
            if (!id) return;
            fetch('/notificacoes/' + encodeURIComponent(id) + '/lida', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                credentials: 'same-origin',
                body: '_csrf_token=' + encodeURIComponent(csrf),
            }).then((r) => r.ok ? r.json() : null)
                .then((dados) => { if (dados && typeof dados.unread !== 'undefined') pintarContador(dados.unread); })
                .catch(() => {});
        };

        if (notifBotao && notifPainel) {
            notifBotao.addEventListener('click', (evento) => {
                evento.stopPropagation();
                const aberto = alternar(notifRoot, notifPainel, notifBotao);
                if (aberto) carregar();
            });
            if (notifPainel) notifPainel.addEventListener('click', (evento) => evento.stopPropagation());

            if (notifLista) {
                notifLista.addEventListener('click', (evento) => {
                    const item = evento.target.closest('[data-notif-id]');
                    if (!item) return;
                    marcar(item.dataset.notifId);
                    item.classList.add('is-read');
                });
            }

            const marcarTodas = notifRoot.querySelector('[data-notif-readall]');
            if (marcarTodas) {
                marcarTodas.addEventListener('click', (evento) => {
                    evento.preventDefault();
                    evento.stopPropagation();
                    fetch('/notificacoes/lidas', {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        },
                        credentials: 'same-origin',
                        body: '_csrf_token=' + encodeURIComponent(csrf),
                    }).then((r) => r.ok ? r.json() : null)
                        .then((dados) => {
                            if (!dados) return;
                            pintarContador(typeof dados.unread === 'undefined' ? 0 : dados.unread);
                            if (notifLista) {
                                notifLista.querySelectorAll('.notif-item').forEach((el) => el.classList.add('is-read'));
                            }
                        })
                        .catch(() => {});
                });
            }

            carregar();
        }

        /* ----- menu do usuário ----- */
        const userRoot = document.querySelector('[data-user-root]');
        const userPainel = userRoot && userRoot.querySelector('[data-user-panel]');
        const userBotao = userRoot && userRoot.querySelector('[data-user-toggle]');
        if (userBotao && userPainel) {
            userBotao.addEventListener('click', (evento) => {
                evento.stopPropagation();
                alternar(userRoot, userPainel, userBotao);
            });
            userPainel.addEventListener('click', (evento) => evento.stopPropagation());
        }

        /* ----- menu "+ Novo" (lançamento, evento, conta, patrimônio) ----- */
        const quickRoot = document.querySelector('[data-quick-root]');
        const quickPainel = quickRoot && quickRoot.querySelector('[data-quick-panel]');
        const quickBotao = quickRoot && quickRoot.querySelector('[data-quick-toggle]');
        if (quickBotao && quickPainel) {
            quickBotao.addEventListener('click', (evento) => {
                evento.stopPropagation();
                alternar(quickRoot, quickPainel, quickBotao);
            });
            quickPainel.addEventListener('click', (evento) => evento.stopPropagation());
        }

        /* copiar a chave do 2FA */
        document.querySelectorAll('[data-copy-target]').forEach((botao) => {
            botao.addEventListener('click', () => {
                const texto = botao.getAttribute('data-copy-target') || '';
                const alvo = document.querySelector(texto);
                if (!alvo) return;
                const valor = (alvo.textContent || '').replace(/\s+/g, '');
                const pronto = () => {
                    const rotulo = botao.getAttribute('data-label') || botao.textContent;
                    botao.setAttribute('data-label', rotulo);
                    botao.textContent = 'Copiado!';
                    setTimeout(() => { botao.textContent = rotulo; }, 1600);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(valor).then(pronto).catch(() => {});
                }
            });
        });

        document.addEventListener('click', () => fecharTodos(null));
        document.addEventListener('keydown', (evento) => {
            if (evento.key === 'Escape') fecharTodos(null);
        });
    };

    /* ---------- 0017 · compartilhar voucher e digitar o código ---------- */
    // Botões com data-copy-text copiam o texto pronto (lista de códigos) ou o
    // conteúdo de um campo indicado em data-copy-from.
    const initPlanShare = () => {
        const botoes = document.querySelectorAll('[data-copy-text], [data-copy-from]');
        if (!botoes.length) return;

        const copiar = (valor, botao) => {
            const rotulo = botao.getAttribute('data-label') || botao.textContent;
            botao.setAttribute('data-label', rotulo);
            const pronto = () => {
                botao.textContent = 'Copiado!';
                setTimeout(() => { botao.textContent = rotulo; }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(valor).then(pronto).catch(() => {});
                return;
            }
            // navegador antigo: seleciona e copia pelo comando nativo
            const area = document.createElement('textarea');
            area.value = valor;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try { document.execCommand('copy'); pronto(); } catch (erro) { /* silencioso */ }
            document.body.removeChild(area);
        };

        botoes.forEach((botao) => {
            botao.addEventListener('click', () => {
                const inline = botao.getAttribute('data-copy-text');
                if (inline !== null) {
                    copiar(inline, botao);
                    return;
                }
                const alvo = document.querySelector(botao.getAttribute('data-copy-from') || '');
                if (!alvo) return;
                copiar(alvo.value || alvo.textContent || '', botao);
            });
        });
    };

    // Código do voucher: sempre em maiúsculas, só letras e números.
    const initPlanCodeInputs = () => {
        document.querySelectorAll('.code-input').forEach((campo) => {
            campo.addEventListener('input', () => {
                const limpo = (campo.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6);
                if (campo.value !== limpo) campo.value = limpo;
            });
        });
    };

    /* ---------- filtro de periodo dos lancamentos ---------- */
    // O seletor mostra mes (padrao), dia, semana, ultimos 3 meses, personalizado
    // e todos. Ao trocar, o formulario ja envia o filtro; "personalizado" abre
    // os campos De/Ate e espera o usuario digitar as datas e clicar em Filtrar.
    const initPeriodFilter = () => {
        const seletor = document.querySelector('[data-period-select]');
        if (!seletor) return;
        const formulario = seletor.form;
        const bloco = formulario ? formulario.querySelector('[data-period-custom]') : null;
        const campoDe = formulario ? formulario.querySelector('[data-period-from]') : null;
        const campoAte = formulario ? formulario.querySelector('[data-period-to]') : null;

        const personalizado = () => seletor.value === 'personalizado';

        const sincronizar = () => {
            if (bloco) bloco.hidden = !personalizado();
            if (!personalizado() || !formulario) return;
            // Sem data preenchida, comeca no mes corrente (padrao do filtro).
            const padraoDe = bloco ? bloco.getAttribute('data-default-from') : '';
            const padraoAte = bloco ? bloco.getAttribute('data-default-to') : '';
            if (campoDe && !campoDe.value && padraoDe) campoDe.value = padraoDe;
            if (campoAte && !campoAte.value && padraoAte) campoAte.value = padraoAte;
        };

        seletor.addEventListener('change', () => {
            sincronizar();
            if (!formulario) return;
            if (personalizado()) {
                // Espera as datas: foca o primeiro campo para digitar.
                if (campoDe) campoDe.focus();
                return;
            }
            // Período pronto (mês, dia, semana, 3 meses, todos): as datas são
            // calculadas no servidor, então não vão sujas na URL.
            if (campoDe) campoDe.value = '';
            if (campoAte) campoAte.value = '';
            if (typeof formulario.requestSubmit === 'function') formulario.requestSubmit();
            else formulario.submit();
        });

        sincronizar();
    };

    /* ---------- barra de cotações do topo (0014) ---------- */
    // O HTML já vem com a última cotação do banco; aqui renovamos por
    // /api/ticker a cada 5 minutos (e quando a aba volta a ficar visível),
    // trocando seta, valor e cor sem recarregar a página.
    const initFxTicker = () => {
        const raiz = document.querySelector('[data-fx-ticker]');
        if (!raiz) return;
        const endpoint = raiz.getAttribute('data-endpoint') || '/api/ticker';
        const INTERVALO = 5 * 60 * 1000;
        const SETAS = { up: '▲', down: '▼', flat: '•' };
        let ultimaBusca = 0;
        let ocupado = false;

        const numero = (valor) => (Number(valor) || 0)
            .toLocaleString('pt-BR', { minimumFractionDigits: (valor > 0 && valor < 1) ? 4 : 2, maximumFractionDigits: (valor > 0 && valor < 1) ? 4 : 2 });

        const pct = (valor) => {
            const n = Number(valor) || 0;
            return (n > 0 ? '+' : '') + n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%';
        };

        const pintar = (itens, atualizadoEm) => {
            (itens || []).forEach((item) => {
                const alvo = raiz.querySelector('[data-fx-item="' + item.code + '"]');
                if (!alvo) return;
                const direcao = item.direction || 'flat';
                const valor = Number(item.rate) || 0;
                const texto = valor > 0 ? numero(valor) : '—';
                const campoValor = alvo.querySelector('[data-fx-rate]');
                const campoPct = alvo.querySelector('[data-fx-pct]');
                const seta = alvo.querySelector('[data-fx-arrow]');
                const mudou = campoValor && campoValor.textContent.trim() !== texto;

                alvo.classList.remove('is-up', 'is-down', 'is-flat');
                alvo.classList.add('is-' + direcao);
                if (campoValor) campoValor.textContent = texto;
                if (campoPct) campoPct.textContent = pct(item.change_pct);
                if (seta) seta.textContent = SETAS[direcao] || '•';
                alvo.setAttribute('title', (item.label || item.code) + ' em reais · variação do dia ' + pct(item.change_pct));

                if (mudou) {
                    alvo.classList.remove('is-changed');
                    // reinicia a animação de piscada
                    void alvo.offsetWidth;
                    alvo.classList.add('is-changed');
                }
            });

            const horario = raiz.querySelector('[data-fx-time]');
            if (horario && atualizadoEm) {
                const quando = new Date(String(atualizadoEm).replace(' ', 'T'));
                if (!Number.isNaN(quando.getTime())) {
                    horario.textContent = 'atualizado ' + quando.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
                    horario.hidden = false;
                }
            }
        };

        const carregar = async () => {
            if (ocupado) return;
            ocupado = true;
            ultimaBusca = Date.now();
            try {
                const resposta = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (resposta.ok) {
                    const dados = await resposta.json();
                    pintar(dados.items, dados.updated_at);
                }
            } catch (erro) {
                // Offline ou API fora: mantém o valor que já está na tela.
            } finally {
                ocupado = false;
            }
        };

        carregar();
        window.setInterval(carregar, INTERVALO);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible' && (Date.now() - ultimaBusca) >= INTERVALO) {
                carregar();
            }
        });
    };

    /* ---------- bootstrap ---------- */
    ready(() => {
        initShell();
        initForms();
        initPasswordToggles();
        initDateMasks();
        initMoneyInputs();
        initDecimalInputs();
        initTextCase();
        initCurrencyFields();
        initTopbarPanels();
        initFxTicker();
        initLogin();
        initRegister();
        initModalityMenu();
        initRowMenus();
        initTransactionSelection();
        initPlanShare();
        initPlanCodeInputs();
        initPeriodFilter();

        const charts = document.querySelectorAll('[data-chart="evolution"]');
        const donuts = document.querySelectorAll('[data-chart="donut"]');
        if (!charts.length && !donuts.length) return;

        const draw = () => {
            charts.forEach(renderEvolution);
            donuts.forEach(renderDonut);
        };
        draw();

        if ('ResizeObserver' in window) {
            let frame = 0;
            const observer = new ResizeObserver(() => {
                cancelAnimationFrame(frame);
                frame = requestAnimationFrame(draw);
            });
            charts.forEach((chart) => observer.observe(chart));
        } else {
            window.addEventListener('resize', draw);
        }
    });
})();
