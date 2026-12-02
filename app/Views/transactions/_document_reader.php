<?php
/**
 * Card de leitura de boleto/conta/cupom.
 * O código de barras e o OCR rodam no navegador (documents.js); a IA é opcional
 * e depende da funcionalidade `ai_ocr` liberada no plano/campanha.
 */
$maxMb = (int) ($_ENV['ATTACHMENT_MAX_MB'] ?? 10);
$usuarioAtual = \App\Core\Auth::user();
$userIdLeitor = (int) ($usuarioAtual->id ?? 0);
$iaResolucao = ['enabled' => false, 'remaining' => null, 'quota' => 0];
$iaLigada = false;
if ($userIdLeitor > 0) {
    try {
        $iaResolucao = \App\Services\FeatureService::resolver($userIdLeitor, 'ai_ocr');
        $usuarioLeitor = (new \App\Models\User())->findById($userIdLeitor);
        $optOut = $usuarioLeitor && (int) ($usuarioLeitor->ai_opt_out ?? 0) === 1;
        $iaLigada = $iaResolucao['enabled']
            && ($iaResolucao['remaining'] === null || $iaResolucao['remaining'] > 0)
            && !$optOut;
    } catch (\Throwable $e) {
        $iaLigada = false;
    }
}
$iaRotulo = \App\Support\Features::curto('ai_ocr');
?>
<section class="doc-reader" data-doc-reader
         data-read-url="/lancamentos/ler-documento"
         data-csrf="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>"
         data-max-mb="<?= $maxMb ?>"
         data-ai-enabled="<?= $iaLigada ? '1' : '0' ?>"
         data-ai-remaining="<?= $iaResolucao['remaining'] === null ? '' : (int) $iaResolucao['remaining'] ?>"
         data-ai-label="<?= htmlspecialchars(\App\Support\Features::rotulo('ai_ocr')) ?>">
    <div class="doc-reader-head">
        <div>
            <span class="eyebrow">Leitura automática</span>
            <h3>Ler boleto, conta ou cupom</h3>
            <p class="field-note">
                Foto, PDF ou código digitado. Foto de perto, papel esticado e boa luz —
                use a câmera do app, não a foto que veio pelo WhatsApp (o WhatsApp reduz a imagem e o QR deixa de ser lido).
            </p>
        </div>
        <span class="doc-reader-badge" aria-hidden="true">📄</span>
    </div>

    <p class="doc-ai-badge" data-doc-ai-badge <?= $iaLigada ? '' : 'hidden' ?>></p>

    <div class="doc-actions">
        <button type="button" class="button button-primary" data-doc-pick>Escolher arquivo</button>
        <button type="button" class="button button-ghost" data-doc-camera>Usar câmera</button>
        <button type="button" class="button button-ghost" data-doc-code-toggle>Digitar código</button>
    </div>

    <input type="file" accept="image/*,application/pdf" data-doc-file hidden>
    <input type="file" accept="image/*" capture="environment" data-doc-camera-file hidden>
    <input type="hidden" name="split_payments" value="" data-split-payments>

    <div class="doc-drop" data-doc-drop tabindex="0" role="button" aria-label="Arraste um arquivo ou toque para escolher">
        <strong>Arraste o arquivo aqui</strong>
        <span>PDF, JPG, PNG ou WEBP — até <?= $maxMb ?> MB</span>
    </div>

    <div class="doc-code" data-doc-code-box hidden>
        <label class="field">
            <span>Linha digitável, código de barras ou chave da NFC-e</span>
            <input type="text" inputmode="numeric" autocomplete="off" placeholder="47, 48 ou 44 dígitos" data-doc-code>
        </label>
        <button type="button" class="button button-primary" data-doc-code-send>Usar este código</button>
    </div>

    <div class="doc-status" data-doc-status hidden>
        <div class="doc-status-text" data-doc-status-text>Preparando leitura…</div>
        <div class="progress-track is-brand"><span class="progress-bar" data-doc-progress style="width:0%"></span></div>
    </div>

    <div class="doc-result" data-doc-result hidden></div>

    <details class="doc-help">
        <summary>O que é lido automaticamente?</summary>
        <ul>
            <li><b>Boleto bancário:</b> linha digitável de 47 dígitos ou código de barras de 44 — valor e vencimento saem do próprio código.</li>
            <li><b>Conta de consumo (água, luz, telefone, IPTU):</b> linha de 48 dígitos começando com 8; o valor é lido nas posições 5 a 15 do código de 44 dígitos e o vencimento, no campo livre.</li>
            <li><b>Cupom fiscal (NFC-e):</b> chave de 44 dígitos, QR Code (inclusive o offline) e valor total; com mais de uma forma de pagamento, você escolhe lançar uma despesa com a soma ou uma por pagamento.</li>
            <li><b>Centro de custo:</b> só é preenchido quando o número de instalação/medidor ou o nome do imóvel aparece no documento.</li>
            <?php if ($iaLigada): ?>
                <li><b>Leitura com IA:</b> ligada no seu plano — a imagem é enviada ao provedor só para ler os dados deste documento e não fica guardada.</li>
            <?php endif; ?>
        </ul>
    </details>
</section>
<script src="/assets/js/documents.js?v=2" defer></script>
