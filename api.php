<?php
/**
 * Endpoint JSON.
 * Ações: send_test, send_batch, save_config, delete_config.
 */
declare(strict_types=1);

ini_set('display_errors', '0');
require __DIR__ . '/mailer.php';

session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

// Token CSRF: impede que outros sites abertos no navegador disparem e-mails por esta app.
$token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
    respond(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 403);
}
session_write_close(); // libera a sessão para requisições concorrentes

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(['ok' => false, 'error' => 'JSON inválido.'], 400);
}

set_time_limit(120);

try {
    switch ($input['action'] ?? '') {
        case 'send_test': {
            $cfg     = mailer_normalize_config((array) ($input['config'] ?? []));
            $to      = mailer_clean_line($input['to'] ?? '');
            $subject = (string) ($input['subject'] ?? '');
            $html    = (string) ($input['html'] ?? '');

            if (!mailer_validate_email($to)) {
                respond(['ok' => false, 'error' => 'Informe um e-mail de teste válido.'], 422);
            }
            try {
                $r = mailer_send($cfg, $to, $subject, $html);
                respond(['ok' => true, 'message' => "E-mail de teste enviado para {$to}.", 'engine' => $r['engine'], 'response' => $r['response'], 'transcript' => $r['transcript']]);
            } catch (MailerException $e) {
                respond(['ok' => false, 'error' => $e->getMessage(), 'transcript' => $e->transcript()]);
            }
        }

        case 'send_batch': {
            $cfg        = mailer_normalize_config((array) ($input['config'] ?? []));
            $subject    = (string) ($input['subject'] ?? '');
            $html       = (string) ($input['html'] ?? '');
            $recipients = array_values(array_filter((array) ($input['recipients'] ?? []), 'is_string'));

            if ($recipients === []) {
                respond(['ok' => false, 'error' => 'Nenhum destinatário informado.'], 422);
            }
            if (count($recipients) > 50) {
                respond(['ok' => false, 'error' => 'Máximo de 50 destinatários por requisição.'], 422);
            }

            $results = [];
            foreach ($recipients as $email) {
                $email = mailer_clean_line($email);
                if (!mailer_validate_email($email)) {
                    $results[] = ['email' => $email, 'status' => 'invalid', 'detail' => 'Endereço inválido.'];
                    continue;
                }
                try {
                    $r = mailer_send($cfg, $email, $subject, $html);
                    $results[] = ['email' => $email, 'status' => 'sent', 'detail' => $r['response']];
                } catch (MailerException $e) {
                    $results[] = ['email' => $email, 'status' => 'error', 'detail' => $e->getMessage()];
                }
            }
            respond(['ok' => true, 'results' => $results]);
        }

        case 'save_config': {
            $cfg = mailer_normalize_config((array) ($input['config'] ?? []));
            $savePassword = filter_var($input['save_password'] ?? false, FILTER_VALIDATE_BOOLEAN);
            mailer_save_config($cfg, $savePassword);
            respond(['ok' => true, 'message' => $savePassword
                ? 'Configuração salva (incluindo senha) em data/config.php.'
                : 'Configuração salva em data/config.php (sem a senha).']);
        }

        case 'delete_config': {
            mailer_delete_saved_config();
            respond(['ok' => true, 'message' => 'Configuração salva removida.']);
        }

        default:
            respond(['ok' => false, 'error' => 'Ação desconhecida.'], 400);
    }
} catch (InvalidArgumentException $e) {
    respond(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    respond(['ok' => false, 'error' => 'Erro interno: ' . $e->getMessage()], 500);
}
