<?php
declare(strict_types=1);

require __DIR__ . '/mailer.php';

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$saved = mailer_load_saved_config();
$bootstrap = [
    'csrf'      => $_SESSION['csrf'],
    'config'    => $saved ?? mailer_default_config(),
    'hasSaved'  => $saved !== null,
    'phpmailer' => mailer_phpmailer_available(),
];
$json = json_encode($bootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Disparador de E-mails HTML</title>
<style>
:root {
  --bg: #f4f5f7; --surface: #ffffff; --surface-2: #f8f9fb; --border: #e2e5ea;
  --text: #1c2028; --muted: #6b7280; --accent: #2f5bea; --accent-ink: #ffffff;
  --ok: #15803d; --ok-bg: #e9f7ee; --err: #b91c1c; --err-bg: #fdecec; --warn: #a16207; --warn-bg: #fdf6e3;
  --radius: 10px; --mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  color-scheme: light;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #111318; --surface: #1a1d24; --surface-2: #20242c; --border: #2d323c;
    --text: #e6e8ec; --muted: #9aa1ad; --accent: #6d8cff; --accent-ink: #0d1020;
    --ok: #4ade80; --ok-bg: #14281c; --err: #f87171; --err-bg: #2c1717; --warn: #facc15; --warn-bg: #2a2410;
    color-scheme: dark;
  }
}
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
header.app { display: flex; align-items: center; gap: 12px; padding: 14px 20px; border-bottom: 1px solid var(--border); background: var(--surface); position: sticky; top: 0; z-index: 5; }
header.app h1 { font-size: 17px; margin: 0; font-weight: 650; }
header.app .spacer { flex: 1; }
.badge { font-size: 12px; padding: 2px 8px; border-radius: 999px; border: 1px solid var(--border); color: var(--muted); background: var(--surface-2); white-space: nowrap; }

main.grid {
  display: grid; gap: 16px; padding: 16px 20px 40px;
  grid-template-columns: 320px minmax(0, 1fr) minmax(0, 1fr);
  grid-template-areas: "smtp compose preview" "test batch log";
}
@media (max-width: 1200px) {
  main.grid { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); grid-template-areas: "smtp test" "compose compose" "preview preview" "batch log"; }
}
@media (max-width: 760px) {
  main.grid { padding: 12px 16px 32px; grid-template-columns: minmax(0, 1fr); grid-template-areas: "smtp" "compose" "preview" "test" "batch" "log"; }
}
#card-smtp { grid-area: smtp; } #card-compose { grid-area: compose; } #card-preview { grid-area: preview; }
#card-test { grid-area: test; } #card-batch { grid-area: batch; } #card-log { grid-area: log; }

.card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px; display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.card h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin: 0; font-weight: 650; display: flex; align-items: center; gap: 8px; }
.card h2 .spacer { flex: 1; }

label { display: block; font-size: 12.5px; font-weight: 600; margin-bottom: 4px; }
label .opt { font-weight: 400; color: var(--muted); }
input[type=text], input[type=email], input[type=password], input[type=number], select, textarea {
  width: 100%; padding: 8px 10px; border: 1px solid var(--border); border-radius: 7px;
  background: var(--surface-2); color: var(--text); font: inherit;
}
input:focus, select:focus, textarea:focus { outline: 2px solid color-mix(in srgb, var(--accent) 45%, transparent); outline-offset: 0; border-color: var(--accent); }
input:disabled { opacity: .5; }
.row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.row.port { grid-template-columns: 90px 1fr; }
.check { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 500; margin: 0; cursor: pointer; }
.pw { display: flex; gap: 6px; }
.pw input { flex: 1; }
details.adv summary { cursor: pointer; color: var(--muted); font-size: 12.5px; }
details.adv[open] summary { margin-bottom: 10px; }
details.adv > div { display: grid; gap: 10px; }
.hint { font-size: 12px; color: var(--muted); margin: 0; }

button, .btn { font: inherit; font-size: 13px; font-weight: 600; padding: 8px 12px; border-radius: 7px; border: 1px solid var(--border); background: var(--surface-2); color: var(--text); cursor: pointer; white-space: nowrap; }
button:hover:not(:disabled) { border-color: var(--muted); }
button:disabled { opacity: .5; cursor: not-allowed; }
button.primary { background: var(--accent); border-color: var(--accent); color: var(--accent-ink); }
button.primary:hover:not(:disabled) { filter: brightness(1.08); border-color: var(--accent); }
button.danger { color: var(--err); }
button.sm { padding: 4px 9px; font-size: 12px; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }

.toolbar { display: flex; flex-wrap: wrap; gap: 4px; padding: 6px; border: 1px solid var(--border); border-bottom: none; border-radius: 7px 7px 0 0; background: var(--surface-2); }
.toolbar button { padding: 4px 9px; font-size: 12.5px; background: var(--surface); }
.toolbar .sep { width: 1px; background: var(--border); margin: 2px 4px; }
#html_editor { flex: 1; min-height: 460px; resize: vertical; font: 12.5px/1.55 var(--mono); border-radius: 0 0 7px 7px; tab-size: 2; white-space: pre; overflow-wrap: normal; overflow: auto; }
.meta { display: flex; justify-content: space-between; gap: 8px; font-size: 12px; color: var(--muted); flex-wrap: wrap; }
.meta .warn { color: var(--warn); }

.seg { display: inline-flex; border: 1px solid var(--border); border-radius: 7px; overflow: hidden; }
.seg button { border: none; border-radius: 0; padding: 4px 10px; font-size: 12px; background: var(--surface-2); color: var(--muted); }
.seg button[aria-pressed=true] { background: var(--accent); color: var(--accent-ink); }
.preview-stage { flex: 1; min-height: 460px; background: repeating-conic-gradient(var(--surface-2) 0 25%, var(--bg) 0 50%) 0 0/16px 16px; border: 1px solid var(--border); border-radius: 7px; display: flex; justify-content: center; overflow: auto; padding: 0; }
.preview-stage.mobile { padding: 16px 0; }
#html_preview { width: 100%; height: 100%; min-height: 460px; border: 0; background: #fff; display: block; }
.preview-stage.mobile #html_preview { width: 375px; max-width: 100%; border-radius: 14px; box-shadow: 0 0 0 8px #2a2d34, 0 8px 30px rgba(0,0,0,.25); min-height: 640px; height: 640px; }

.result { border-radius: 7px; padding: 10px 12px; font-size: 13px; border: 1px solid transparent; word-break: break-word; }
.result.ok { background: var(--ok-bg); color: var(--ok); border-color: color-mix(in srgb, var(--ok) 30%, transparent); }
.result.err { background: var(--err-bg); color: var(--err); border-color: color-mix(in srgb, var(--err) 30%, transparent); }
.result.info { background: var(--surface-2); color: var(--muted); border-color: var(--border); }
.result details { margin-top: 6px; color: var(--muted); }
.result pre { max-height: 220px; overflow: auto; font: 11.5px/1.5 var(--mono); background: var(--surface); color: var(--text); padding: 8px; border-radius: 6px; border: 1px solid var(--border); white-space: pre-wrap; margin: 6px 0 0; }

#recipients_list { min-height: 200px; resize: vertical; font: 12.5px/1.55 var(--mono); }
.stats { display: flex; gap: 6px; flex-wrap: wrap; font-size: 12px; }
.stats span { padding: 2px 8px; border-radius: 999px; background: var(--surface-2); border: 1px solid var(--border); }
.stats .v { color: var(--ok); } .stats .i { color: var(--err); } .stats .d { color: var(--warn); }

.progress { height: 8px; border-radius: 999px; background: var(--surface-2); border: 1px solid var(--border); overflow: hidden; }
.progress > div { height: 100%; width: 0; background: var(--accent); transition: width .2s; }
.summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
.summary div { background: var(--surface-2); border: 1px solid var(--border); border-radius: 7px; padding: 8px; text-align: center; }
.summary b { display: block; font-size: 18px; font-variant-numeric: tabular-nums; }
.summary small { color: var(--muted); font-size: 11.5px; }
.log-wrap { border: 1px solid var(--border); border-radius: 7px; overflow: auto; max-height: 360px; min-height: 140px; }
table.log { width: 100%; border-collapse: collapse; font-size: 12.5px; }
table.log th, table.log td { text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--border); vertical-align: top; }
table.log th { position: sticky; top: 0; background: var(--surface-2); font-size: 11.5px; color: var(--muted); font-weight: 600; }
table.log td:first-child { color: var(--muted); font-variant-numeric: tabular-nums; width: 1%; }
table.log td.email { font-family: var(--mono); word-break: break-all; }
table.log td.detail { color: var(--muted); word-break: break-word; }
.st { font-weight: 600; white-space: nowrap; }
.st.sent { color: var(--ok); } .st.error { color: var(--err); } .st.invalid { color: var(--warn); } .st.pending { color: var(--muted); }
.empty { color: var(--muted); text-align: center; padding: 24px 8px !important; }

#toast { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%) translateY(20px); opacity: 0; pointer-events: none; transition: .2s; z-index: 20; max-width: calc(100% - 32px); }
#toast.show { opacity: 1; transform: translateX(-50%); }
</style>
</head>
<body>
<header class="app">
  <h1>Disparador de E-mails HTML</h1>
  <span class="spacer"></span>
  <span class="badge" id="engine_badge"></span>
</header>

<main class="grid">
  <!-- 3.1 Configuração SMTP -->
  <section class="card" id="card-smtp">
    <h2>Configuração SMTP</h2>
    <form id="smtp_form" autocomplete="off" onsubmit="return false" style="display:grid;gap:10px">
      <div>
        <label for="smtp_host">Host SMTP</label>
        <input type="text" id="smtp_host" name="smtp_host" placeholder="smtp.exemplo.com.br" required>
      </div>
      <div class="row port">
        <div>
          <label for="smtp_port">Porta</label>
          <input type="number" id="smtp_port" name="smtp_port" min="1" max="65535" required>
        </div>
        <div>
          <label for="smtp_security">Segurança</label>
          <select id="smtp_security" name="smtp_security">
            <option value="tls">TLS / STARTTLS</option>
            <option value="ssl">SSL / SMTPS</option>
            <option value="none">Nenhuma</option>
          </select>
        </div>
      </div>
      <label class="check"><input type="checkbox" id="smtp_auth" name="smtp_auth"> Requer autenticação SMTP</label>
      <div>
        <label for="smtp_user">Usuário SMTP</label>
        <input type="text" id="smtp_user" name="smtp_user" autocomplete="off">
      </div>
      <div>
        <label for="smtp_pass">Senha / App Password</label>
        <div class="pw">
          <input type="password" id="smtp_pass" name="smtp_pass" autocomplete="new-password">
          <button type="button" class="sm" id="toggle_pass" aria-label="Mostrar senha">Mostrar</button>
        </div>
      </div>
      <div>
        <label for="from_email">E-mail do remetente (From)</label>
        <input type="email" id="from_email" name="from_email" placeholder="contato@exemplo.com.br" required>
      </div>
      <div>
        <label for="from_name">Nome do remetente <span class="opt">(opcional)</span></label>
        <input type="text" id="from_name" name="from_name">
      </div>
      <details class="adv">
        <summary>Avançado</summary>
        <div>
          <div>
            <label for="engine">Motor de envio</label>
            <select id="engine" name="engine">
              <option value="auto">Automático</option>
              <option value="native">SMTP nativo (PHP puro)</option>
              <option value="phpmailer">PHPMailer</option>
            </select>
          </div>
          <label class="check"><input type="checkbox" id="smtp_insecure" name="smtp_insecure"> Ignorar validação do certificado TLS</label>
          <p class="hint">Use só para servidores de teste com certificado autoassinado.</p>
        </div>
      </details>
      <label class="check"><input type="checkbox" id="save_password"> Salvar a senha junto</label>
      <div class="actions">
        <button type="button" id="btn_save_config">Salvar configuração</button>
        <button type="button" id="btn_delete_config" class="danger">Esquecer</button>
      </div>
      <p class="hint">Fica em <code>data/config.php</code>, fora do git e inacessível via navegador.</p>
    </form>
  </section>

  <!-- 3.2 Editor HTML -->
  <section class="card" id="card-compose">
    <h2>Mensagem</h2>
    <div>
      <label for="subject">Assunto do e-mail</label>
      <input type="text" id="subject" name="subject" placeholder="Ex.: Novidades de novembro" required>
    </div>
    <div style="display:flex;flex-direction:column;flex:1;min-height:0">
      <div class="toolbar" role="toolbar" aria-label="Inserir HTML">
        <button type="button" data-cmd="bold" title="Negrito (Ctrl+B)"><b>B</b></button>
        <button type="button" data-cmd="italic" title="Itálico (Ctrl+I)"><i>I</i></button>
        <button type="button" data-cmd="link" title="Link (Ctrl+K)">Link</button>
        <span class="sep"></span>
        <button type="button" data-cmd="h2">H2</button>
        <button type="button" data-cmd="p">Parágrafo</button>
        <button type="button" data-cmd="button">Botão / CTA</button>
        <button type="button" data-cmd="image">Imagem</button>
        <button type="button" data-cmd="hr">Divisor</button>
        <span class="sep"></span>
        <button type="button" data-cmd="template" title="Substituir pelo template base">Template base</button>
        <button type="button" data-cmd="clear">Limpar</button>
      </div>
      <textarea id="html_editor" spellcheck="false" aria-label="Código HTML do e-mail"></textarea>
    </div>
    <div class="meta">
      <span id="char_count">0 caracteres</span>
      <span id="size_hint"></span>
    </div>
  </section>

  <!-- 3.3 Preview -->
  <section class="card" id="card-preview">
    <h2>
      Preview
      <span class="spacer"></span>
      <label class="check" style="text-transform:none;letter-spacing:0;font-size:12px;color:var(--muted)"><input type="checkbox" id="auto_preview" checked> Ao vivo</label>
      <button type="button" class="sm" id="btn_refresh_preview" style="text-transform:none;letter-spacing:0">Atualizar</button>
      <span class="seg" role="group" aria-label="Largura do preview">
        <button type="button" data-view="desktop" aria-pressed="true">Desktop</button>
        <button type="button" data-view="mobile" aria-pressed="false">Mobile</button>
      </span>
    </h2>
    <div class="preview-stage" id="preview_stage">
      <iframe id="html_preview" sandbox="" title="Pré-visualização do e-mail"></iframe>
    </div>
  </section>

  <!-- 3.4 E-mail de teste -->
  <section class="card" id="card-test">
    <h2>E-mail de teste</h2>
    <div>
      <label for="test_email">Enviar para</label>
      <input type="email" id="test_email" placeholder="voce@exemplo.com.br">
    </div>
    <button type="button" class="primary" id="btn_send_test">Enviar e-mail de teste</button>
    <div id="test_result" hidden></div>
  </section>

  <!-- 3.5 Destinatários e disparo -->
  <section class="card" id="card-batch">
    <h2>Destinatários</h2>
    <div>
      <label for="recipients_list">Lista de e-mails <span class="opt">— um por linha, ou separados por vírgula / ponto e vírgula</span></label>
      <textarea id="recipients_list" spellcheck="false" placeholder="ana@exemplo.com&#10;bruno@exemplo.com; carla@exemplo.com"></textarea>
    </div>
    <div class="stats" id="recipient_stats"></div>
    <div class="row">
      <div>
        <label for="interval_ms">Intervalo entre envios (ms)</label>
        <input type="number" id="interval_ms" min="0" step="100" value="1000">
      </div>
      <div style="display:flex;align-items:flex-end">
        <button type="button" id="btn_validate" style="width:100%">Validar / limpar lista</button>
      </div>
    </div>
    <div class="actions">
      <button type="button" class="primary" id="btn_start">Iniciar disparo</button>
      <button type="button" id="btn_stop" class="danger" disabled>Parar</button>
    </div>
  </section>

  <!-- Log / progresso -->
  <section class="card" id="card-log">
    <h2>Progresso <span class="spacer"></span>
      <button type="button" class="sm" id="btn_export" style="text-transform:none;letter-spacing:0" disabled>Exportar CSV</button>
    </h2>
    <div class="progress" aria-hidden="true"><div id="progress_bar"></div></div>
    <div class="summary">
      <div><b id="sum_total">0</b><small>Processados</small></div>
      <div><b id="sum_sent" style="color:var(--ok)">0</b><small>Enviados</small></div>
      <div><b id="sum_error" style="color:var(--err)">0</b><small>Falhas</small></div>
      <div><b id="sum_invalid" style="color:var(--warn)">0</b><small>Inválidos</small></div>
    </div>
    <div id="batch_status" class="hint" aria-live="polite"></div>
    <div class="log-wrap">
      <table class="log">
        <thead><tr><th>#</th><th>E-mail</th><th>Status</th><th>Detalhe</th></tr></thead>
        <tbody id="log_body"><tr><td colspan="4" class="empty">Nenhum disparo ainda.</td></tr></tbody>
      </table>
    </div>
  </section>
</main>

<div id="toast" class="result"></div>

<script type="text/html" id="base_template"><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Novidades</title>
</head>
<body style="margin:0;padding:0;background:#f2f4f7;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f4f7;">
    <tr>
      <td align="center" style="padding:32px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border-radius:8px;">
          <tr>
            <td style="padding:32px 32px 8px;font-family:Arial,Helvetica,sans-serif;">
              <h1 style="margin:0 0 16px;font-size:24px;line-height:1.3;color:#111827;">Olá!</h1>
              <p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#374151;">
                Este é o template base. Edite o texto, troque as cores e use a barra de ferramentas para inserir títulos, botões e imagens.
              </p>
            </td>
          </tr>
          <tr>
            <td align="center" style="padding:8px 32px 24px;">
              <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  <td style="border-radius:6px;background:#2f5bea;">
                    <a href="https://exemplo.com.br" style="display:inline-block;padding:12px 28px;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;">Saiba mais</a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 32px 32px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#9ca3af;border-top:1px solid #e5e7eb;">
              Você recebeu este e-mail porque se cadastrou em nosso site.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
</script>

<script>
(() => {
  'use strict';
  const BOOT = <?= $json ?>;
  const $ = (id) => document.getElementById(id);
  const editor = $('html_editor');
  const preview = $('html_preview');
  const BASE_TEMPLATE = $('base_template').textContent.trim() + '\n';
  const EMAIL_RE = /^[^\s@<>()[\]\\,;:"]+@[^\s@<>()[\]\\,;:"]+\.[^\s@<>()[\]\\,;:"]{2,}$/;

  /* ---------- armazenamento local (rascunho) ---------- */
  const store = {
    get(k) { try { return localStorage.getItem('mailer.' + k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem('mailer.' + k, v); } catch {} },
  };

  /* ---------- toast ---------- */
  let toastTimer;
  function toast(msg, kind = 'ok') {
    const t = $('toast');
    t.className = 'result ' + kind + ' show';
    t.textContent = msg;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => t.classList.remove('show'), 3500);
  }

  /* ---------- API ---------- */
  async function api(action, payload = {}) {
    let res;
    try {
      res = await fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': BOOT.csrf },
        body: JSON.stringify({ action, ...payload }),
      });
    } catch (e) {
      return { ok: false, error: 'Falha de rede: ' + e.message };
    }
    try { return await res.json(); }
    catch { return { ok: false, error: `Resposta inválida do servidor (HTTP ${res.status}).` }; }
  }

  /* ---------- 3.1 Configuração SMTP ---------- */
  const cfgFields = ['smtp_host', 'smtp_port', 'smtp_security', 'smtp_auth', 'smtp_user', 'smtp_pass', 'from_email', 'from_name', 'smtp_insecure', 'engine'];
  const DEFAULT_PORTS = { tls: '587', ssl: '465', none: '25' };

  function fillConfig(cfg) {
    for (const k of cfgFields) {
      const el = $(k);
      if (!el || cfg[k] === undefined) continue;
      if (el.type === 'checkbox') el.checked = !!cfg[k]; else el.value = cfg[k];
    }
    $('save_password').checked = !!cfg.password_saved;
    syncAuth();
  }
  function readConfig() {
    const cfg = {};
    for (const k of cfgFields) {
      const el = $(k);
      cfg[k] = el.type === 'checkbox' ? el.checked : el.value.trim();
    }
    cfg.smtp_pass = $('smtp_pass').value; // senha sem trim
    return cfg;
  }
  function validateConfig(cfg) {
    if (!cfg.smtp_host) return 'Informe o Host SMTP.';
    if (!(+cfg.smtp_port >= 1 && +cfg.smtp_port <= 65535)) return 'Porta SMTP inválida.';
    if (cfg.smtp_auth && !cfg.smtp_user) return 'Informe o usuário SMTP.';
    if (!EMAIL_RE.test(cfg.from_email)) return 'E-mail do remetente inválido.';
    return null;
  }
  function syncAuth() {
    const on = $('smtp_auth').checked;
    $('smtp_user').disabled = !on;
    $('smtp_pass').disabled = !on;
  }

  $('smtp_auth').addEventListener('change', syncAuth);
  $('smtp_security').addEventListener('change', (e) => {
    const port = $('smtp_port');
    if (!port.value || Object.values(DEFAULT_PORTS).includes(port.value)) port.value = DEFAULT_PORTS[e.target.value];
  });
  $('toggle_pass').addEventListener('click', (e) => {
    const p = $('smtp_pass');
    const show = p.type === 'password';
    p.type = show ? 'text' : 'password';
    e.target.textContent = show ? 'Ocultar' : 'Mostrar';
    e.target.setAttribute('aria-label', show ? 'Ocultar senha' : 'Mostrar senha');
  });
  if (!BOOT.phpmailer) {
    $('engine').querySelector('option[value=phpmailer]').disabled = true;
    $('engine').querySelector('option[value=phpmailer]').textContent = 'PHPMailer (não instalado)';
  }
  function updateEngineBadge() {
    const v = $('engine').value;
    const eff = v === 'auto' ? (BOOT.phpmailer ? 'phpmailer' : 'native') : v;
    $('engine_badge').textContent = 'Motor: ' + (eff === 'phpmailer' ? 'PHPMailer' : 'SMTP nativo');
  }
  $('engine').addEventListener('change', updateEngineBadge);

  $('btn_save_config').addEventListener('click', async () => {
    const cfg = readConfig();
    const err = validateConfig(cfg);
    if (err) return toast(err, 'err');
    const r = await api('save_config', { config: cfg, save_password: $('save_password').checked });
    toast(r.ok ? r.message : r.error, r.ok ? 'ok' : 'err');
  });
  $('btn_delete_config').addEventListener('click', async () => {
    if (!confirm('Remover a configuração SMTP salva neste computador?')) return;
    const r = await api('delete_config');
    toast(r.ok ? r.message : r.error, r.ok ? 'ok' : 'err');
  });

  /* ---------- 3.2 Editor ---------- */
  function insert(text, selectInner) {
    editor.focus();
    const start = editor.selectionStart;
    // execCommand preserva o histórico de desfazer (Ctrl+Z); fallback para setRangeText.
    if (!document.execCommand || !document.execCommand('insertText', false, text)) {
      editor.setRangeText(text, editor.selectionStart, editor.selectionEnd, 'end');
      editor.dispatchEvent(new Event('input'));
    }
    if (selectInner) {
      const i = text.indexOf(selectInner);
      if (i >= 0) editor.setSelectionRange(start + i, start + i + selectInner.length);
    }
  }
  const selected = () => editor.value.slice(editor.selectionStart, editor.selectionEnd);
  const escAttr = (s) => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
  const FONT = 'font-family:Arial,Helvetica,sans-serif;';

  const commands = {
    bold() { const s = selected() || 'texto'; insert(`<strong>${s}</strong>`, s); },
    italic() { const s = selected() || 'texto'; insert(`<em>${s}</em>`, s); },
    link() {
      const url = prompt('URL do link:', 'https://');
      if (!url) return;
      const s = selected() || 'texto do link';
      insert(`<a href="${escAttr(url)}" style="color:#2f5bea;">${s}</a>`, s);
    },
    h2() { const s = selected() || 'Título'; insert(`<h2 style="margin:0 0 12px;${FONT}font-size:20px;line-height:1.3;color:#111827;">${s}</h2>`, s); },
    p() { const s = selected() || 'Seu texto aqui.'; insert(`<p style="margin:0 0 16px;${FONT}font-size:16px;line-height:1.6;color:#374151;">${s}</p>`, s); },
    button() {
      const url = prompt('URL do botão:', 'https://');
      if (!url) return;
      const label = selected() || prompt('Texto do botão:', 'Saiba mais') || 'Saiba mais';
      insert(
`<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:16px 0;">
  <tr>
    <td style="border-radius:6px;background:#2f5bea;">
      <a href="${escAttr(url)}" style="display:inline-block;padding:12px 28px;${FONT}font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;">${label}</a>
    </td>
  </tr>
</table>`);
    },
    image() {
      const url = prompt('URL da imagem (https://…):', 'https://');
      if (!url) return;
      const alt = prompt('Texto alternativo (alt):', '') || '';
      insert(`<img src="${escAttr(url)}" alt="${escAttr(alt)}" width="600" style="display:block;width:100%;max-width:600px;height:auto;border:0;">`);
    },
    hr() { insert(`<hr style="border:none;border-top:1px solid #e5e7eb;margin:24px 0;">`); },
    template() {
      if (editor.value.trim() && !confirm('Substituir o conteúdo atual pelo template base?')) return;
      editor.select();
      insert(BASE_TEMPLATE);
      editor.setSelectionRange(0, 0);
      editor.scrollTop = 0;
    },
    clear() {
      if (editor.value.trim() && !confirm('Apagar todo o HTML do editor?')) return;
      editor.select();
      if (!document.execCommand('delete')) { editor.value = ''; }
      editor.dispatchEvent(new Event('input'));
    },
  };
  document.querySelectorAll('.toolbar [data-cmd]').forEach((b) =>
    b.addEventListener('click', () => commands[b.dataset.cmd]()));

  editor.addEventListener('keydown', (e) => {
    if (e.key === 'Tab' && !e.shiftKey && !e.ctrlKey && !e.metaKey && !e.altKey) {
      e.preventDefault();
      insert('  ');
      return;
    }
    if (e.ctrlKey || e.metaKey) {
      const map = { b: 'bold', i: 'italic', k: 'link' };
      const cmd = map[e.key.toLowerCase()];
      if (cmd) { e.preventDefault(); commands[cmd](); }
    }
  });

  function updateCounter() {
    const n = editor.value.length;
    const bytes = new Blob([editor.value]).size;
    $('char_count').textContent = `${n.toLocaleString('pt-BR')} caracteres · ${(bytes / 1024).toFixed(1).replace('.', ',')} KB`;
    const hint = $('size_hint');
    if (bytes > 102 * 1024) { hint.textContent = 'Acima de 102 KB: o Gmail vai cortar a mensagem.'; hint.className = 'warn'; }
    else { hint.textContent = ''; hint.className = ''; }
  }

  /* ---------- 3.3 Preview ---------- */
  function renderPreview() { preview.srcdoc = editor.value; }
  let previewTimer;
  editor.addEventListener('input', () => {
    updateCounter();
    store.set('html', editor.value);
    if ($('auto_preview').checked) {
      clearTimeout(previewTimer);
      previewTimer = setTimeout(renderPreview, 250);
    }
  });
  $('btn_refresh_preview').addEventListener('click', renderPreview);
  $('auto_preview').addEventListener('change', (e) => { if (e.target.checked) renderPreview(); });
  document.querySelectorAll('.seg [data-view]').forEach((b) => b.addEventListener('click', () => {
    document.querySelectorAll('.seg [data-view]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    $('preview_stage').classList.toggle('mobile', b.dataset.view === 'mobile');
  }));

  /* ---------- validação da mensagem ---------- */
  function readMessage() {
    return { subject: $('subject').value.trim(), html: editor.value };
  }
  function precheck() {
    const config = readConfig();
    const msg = readMessage();
    const err = validateConfig(config)
      || (!msg.subject && 'Informe o assunto do e-mail.')
      || (!msg.html.trim() && 'O HTML do e-mail está vazio.');
    if (err) { toast(err, 'err'); return null; }
    return { config, ...msg };
  }

  /* ---------- 3.4 E-mail de teste ---------- */
  function showResult(el, ok, text, transcript) {
    el.hidden = false;
    el.className = 'result ' + (ok === null ? 'info' : ok ? 'ok' : 'err');
    el.textContent = text;
    if (transcript && transcript.length) {
      const d = document.createElement('details');
      const s = document.createElement('summary');
      s.textContent = 'Ver diálogo SMTP';
      const pre = document.createElement('pre');
      pre.textContent = transcript.join('\n');
      d.append(s, pre);
      el.append(d);
    }
  }
  $('btn_send_test').addEventListener('click', async () => {
    const data = precheck();
    if (!data) return;
    const to = $('test_email').value.trim();
    if (!EMAIL_RE.test(to)) return toast('Informe um e-mail de teste válido.', 'err');
    const btn = $('btn_send_test');
    btn.disabled = true;
    showResult($('test_result'), null, `Enviando para ${to}…`);
    const r = await api('send_test', { ...data, to });
    btn.disabled = false;
    showResult($('test_result'), r.ok, r.ok ? `${r.message} ${r.response ? '— ' + r.response : ''}` : `Erro: ${r.error}`, r.transcript);
  });

  /* ---------- 3.5 Destinatários ---------- */
  function parseRecipients(text) {
    const valid = [], invalid = [], seen = new Set();
    let duplicates = 0;
    for (let raw of text.split(/[\n\r,;]+/)) {
      raw = raw.trim();
      if (!raw) continue;
      const m = raw.match(/<([^>]+)>/); // "Nome <email@x.com>"
      const email = (m ? m[1] : raw).trim();
      if (!EMAIL_RE.test(email)) { invalid.push(raw); continue; }
      const key = email.toLowerCase();
      if (seen.has(key)) { duplicates++; continue; }
      seen.add(key);
      valid.push(email);
    }
    return { valid, invalid, duplicates };
  }
  function renderStats(p) {
    const box = $('recipient_stats');
    box.replaceChildren();
    const add = (cls, text, title) => { const s = document.createElement('span'); s.className = cls; s.textContent = text; if (title) s.title = title; box.append(s); };
    add('v', `${p.valid.length} válidos`);
    if (p.invalid.length) add('i', `${p.invalid.length} inválidos`, p.invalid.slice(0, 20).join('\n'));
    if (p.duplicates) add('d', `${p.duplicates} duplicados`);
  }
  let statsTimer;
  $('recipients_list').addEventListener('input', () => {
    store.set('recipients', $('recipients_list').value);
    clearTimeout(statsTimer);
    statsTimer = setTimeout(() => renderStats(parseRecipients($('recipients_list').value)), 200);
  });
  $('btn_validate').addEventListener('click', () => {
    const p = parseRecipients($('recipients_list').value);
    renderStats(p);
    if (!p.invalid.length && !p.duplicates) return toast(`${p.valid.length} e-mails válidos, nada a limpar.`);
    const msg = `Encontrados ${p.valid.length} válidos, ${p.invalid.length} inválidos e ${p.duplicates} duplicados.\n\n`
      + (p.invalid.length ? 'Inválidos:\n' + p.invalid.slice(0, 15).join('\n') + (p.invalid.length > 15 ? '\n…' : '') + '\n\n' : '')
      + 'Remover inválidos e duplicados da lista?';
    if (confirm(msg)) {
      $('recipients_list').value = p.valid.join('\n');
      $('recipients_list').dispatchEvent(new Event('input'));
      toast('Lista limpa.');
    }
  });

  /* ---------- Disparo ---------- */
  let running = false, stopRequested = false, logRows = [];
  const STATUS_LABEL = { sent: 'Enviado', error: 'Erro', invalid: 'Inválido', pending: 'Enviando…' };
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

  function addLogRow(i, email, status, detail) {
    const tr = document.createElement('tr');
    tr.innerHTML = '<td></td><td class="email"></td><td><span class="st"></span></td><td class="detail"></td>';
    tr.children[0].textContent = i;
    tr.children[1].textContent = email;
    $('log_body').append(tr);
    const row = { i, email, status, detail, tr };
    setLogRow(row, status, detail);
    logRows.push(row);
    tr.scrollIntoView({ block: 'nearest' });
    return row;
  }
  function setLogRow(row, status, detail) {
    row.status = status; row.detail = detail || '';
    const st = row.tr.querySelector('.st');
    st.className = 'st ' + status;
    st.textContent = STATUS_LABEL[status];
    row.tr.children[3].textContent = row.detail;
  }
  function updateSummary(total) {
    const c = { sent: 0, error: 0, invalid: 0 };
    for (const r of logRows) if (c[r.status] !== undefined) c[r.status]++;
    const done = c.sent + c.error + c.invalid;
    $('sum_total').textContent = done;
    $('sum_sent').textContent = c.sent;
    $('sum_error').textContent = c.error;
    $('sum_invalid').textContent = c.invalid;
    $('progress_bar').style.width = total ? (done / total * 100) + '%' : '0';
    return c;
  }
  function setRunning(on) {
    running = on;
    $('btn_start').disabled = on;
    $('btn_stop').disabled = !on;
    $('btn_send_test').disabled = on;
    $('btn_export').disabled = on || !logRows.length;
  }

  $('btn_start').addEventListener('click', async () => {
    if (running) return;
    const data = precheck();
    if (!data) return;
    const p = parseRecipients($('recipients_list').value);
    renderStats(p);
    if (!p.valid.length) return toast('Nenhum e-mail válido na lista.', 'err');
    const interval = Math.max(0, parseInt($('interval_ms').value, 10) || 0);

    const ok = confirm(
      `Confirmar disparo?\n\nAssunto: ${data.subject}\nDestinatários válidos: ${p.valid.length}`
      + (p.invalid.length ? `\nInválidos (serão ignorados): ${p.invalid.length}` : '')
      + `\nIntervalo: ${interval} ms\nRemetente: ${data.config.from_email}`
    );
    if (!ok) return;

    logRows = [];
    $('log_body').replaceChildren();
    const total = p.valid.length + p.invalid.length;
    let n = 0;
    for (const bad of p.invalid) addLogRow(++n, bad, 'invalid', 'Formato de e-mail inválido.');
    updateSummary(total);

    stopRequested = false;
    setRunning(true);
    const started = Date.now();

    for (let k = 0; k < p.valid.length; k++) {
      if (stopRequested) break;
      const email = p.valid[k];
      $('batch_status').textContent = `Enviando ${k + 1} de ${p.valid.length}…`;
      const row = addLogRow(++n, email, 'pending', '');
      const r = await api('send_batch', { ...data, recipients: [email] });
      if (r.ok && r.results && r.results[0]) setLogRow(row, r.results[0].status, r.results[0].detail);
      else setLogRow(row, 'error', r.error || 'Falha desconhecida.');
      updateSummary(total);
      if (k < p.valid.length - 1 && interval && !stopRequested) await sleep(interval);
    }

    const c = updateSummary(total);
    const secs = Math.round((Date.now() - started) / 1000);
    const pending = total - (c.sent + c.error + c.invalid);
    $('batch_status').textContent = (stopRequested ? 'Disparo interrompido. ' : 'Disparo concluído. ')
      + `${c.sent} enviados, ${c.error} falhas, ${c.invalid} inválidos`
      + (pending ? `, ${pending} não processados` : '') + ` — ${secs}s.`;
    setRunning(false);
    toast(stopRequested ? 'Disparo interrompido.' : 'Disparo concluído.', c.error ? 'err' : 'ok');
  });
  $('btn_stop').addEventListener('click', () => {
    stopRequested = true;
    $('btn_stop').disabled = true;
    $('batch_status').textContent = 'Parando após o envio atual…';
  });
  window.addEventListener('beforeunload', (e) => { if (running) { e.preventDefault(); e.returnValue = ''; } });

  $('btn_export').addEventListener('click', () => {
    const esc = (v) => '"' + String(v).replace(/"/g, '""') + '"';
    const lines = [['#', 'email', 'status', 'detalhe'].join(';')]
      .concat(logRows.map((r) => [r.i, esc(r.email), STATUS_LABEL[r.status], esc(r.detail)].join(';')));
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `disparo-${new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-')}.csv`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  });

  /* ---------- inicialização ---------- */
  fillConfig(BOOT.config);
  updateEngineBadge();
  editor.value = store.get('html') ?? BASE_TEMPLATE;
  $('subject').value = store.get('subject') ?? '';
  $('recipients_list').value = store.get('recipients') ?? '';
  $('test_email').value = store.get('test_email') ?? '';
  $('interval_ms').value = store.get('interval') ?? '1000';
  $('subject').addEventListener('input', (e) => store.set('subject', e.target.value));
  $('test_email').addEventListener('input', (e) => store.set('test_email', e.target.value));
  $('interval_ms').addEventListener('input', (e) => store.set('interval', e.target.value));
  updateCounter();
  renderPreview();
  if ($('recipients_list').value.trim()) renderStats(parseRecipients($('recipients_list').value));
})();
</script>
</body>
</html>
