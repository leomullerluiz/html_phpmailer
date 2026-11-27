<?php
/**
 * Lógica de envio SMTP.
 *
 * - Usa PHPMailer automaticamente se instalado via Composer (vendor/autoload.php).
 * - Caso contrário, usa o cliente SMTP nativo abaixo (stream_socket_client),
 *   com suporte a SSL/SMTPS, STARTTLS e AUTH LOGIN / AUTH PLAIN.
 */
declare(strict_types=1);

const MAILER_DATA_DIR    = __DIR__ . '/data';
const MAILER_CONFIG_FILE = MAILER_DATA_DIR . '/config.php';

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

final class MailerException extends RuntimeException
{
    /** @param string[] $transcript */
    public function __construct(string $message, private array $transcript = [])
    {
        parent::__construct($message);
    }

    /** @return string[] */
    public function transcript(): array
    {
        return $this->transcript;
    }
}

/* -------------------------------------------------------------------------
 * Configuração
 * ---------------------------------------------------------------------- */

function mailer_phpmailer_available(): bool
{
    return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
}

function mailer_default_config(): array
{
    return [
        'smtp_host'     => '',
        'smtp_port'     => 587,
        'smtp_security' => 'tls',
        'smtp_auth'     => true,
        'smtp_user'     => '',
        'smtp_pass'     => '',
        'from_email'    => '',
        'from_name'     => '',
        'smtp_insecure' => false,
        'engine'        => 'auto',
    ];
}

/** Remove quebras de linha (evita injeção de cabeçalhos/comandos SMTP). */
function mailer_clean_line(mixed $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], '', (string) $value));
}

function mailer_validate_email(string $email): bool
{
    return $email !== ''
        && !preg_match('/[\r\n\0]/', $email)
        && filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false;
}

/**
 * Valida e normaliza a configuração SMTP vinda do formulário.
 * @throws InvalidArgumentException
 */
function mailer_normalize_config(array $in): array
{
    $cfg = mailer_default_config();

    $cfg['smtp_host'] = mailer_clean_line($in['smtp_host'] ?? '');
    if ($cfg['smtp_host'] === '') {
        throw new InvalidArgumentException('Informe o Host SMTP.');
    }
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $cfg['smtp_host'])) {
        throw new InvalidArgumentException('Host SMTP inválido.');
    }

    $port = filter_var($in['smtp_port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false) {
        throw new InvalidArgumentException('Porta SMTP inválida (1–65535).');
    }
    $cfg['smtp_port'] = $port;

    $security = strtolower(mailer_clean_line($in['smtp_security'] ?? 'tls'));
    if (!in_array($security, ['none', 'tls', 'ssl'], true)) {
        throw new InvalidArgumentException('Tipo de segurança inválido.');
    }
    $cfg['smtp_security'] = $security;

    $cfg['smtp_auth'] = filter_var($in['smtp_auth'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $cfg['smtp_user'] = mailer_clean_line($in['smtp_user'] ?? '');
    $cfg['smtp_pass'] = str_replace(["\r", "\n", "\0"], '', (string) ($in['smtp_pass'] ?? ''));
    if ($cfg['smtp_auth'] && $cfg['smtp_user'] === '') {
        throw new InvalidArgumentException('Informe o usuário SMTP (ou desmarque "Requer autenticação").');
    }

    $cfg['from_email'] = mailer_clean_line($in['from_email'] ?? '');
    if (!mailer_validate_email($cfg['from_email'])) {
        throw new InvalidArgumentException('E-mail do remetente inválido.');
    }
    $cfg['from_name'] = mailer_clean_line($in['from_name'] ?? '');

    $cfg['smtp_insecure'] = filter_var($in['smtp_insecure'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $engine = mailer_clean_line($in['engine'] ?? 'auto');
    $cfg['engine'] = in_array($engine, ['auto', 'native', 'phpmailer'], true) ? $engine : 'auto';

    return $cfg;
}

/* -------------------------------------------------------------------------
 * Persistência local (data/config.php — fora do alcance HTTP e do git)
 * ---------------------------------------------------------------------- */

function mailer_load_saved_config(): ?array
{
    if (!is_file(MAILER_CONFIG_FILE)) {
        return null;
    }
    $data = (static fn () => include MAILER_CONFIG_FILE)();
    return is_array($data) ? array_merge(mailer_default_config(), $data) : null;
}

function mailer_save_config(array $cfg, bool $savePassword): void
{
    if (!is_dir(MAILER_DATA_DIR) && !mkdir(MAILER_DATA_DIR, 0700, true) && !is_dir(MAILER_DATA_DIR)) {
        throw new RuntimeException('Não foi possível criar a pasta data/.');
    }
    if (!$savePassword) {
        $cfg['smtp_pass'] = '';
    }
    $cfg['password_saved'] = $savePassword && $cfg['smtp_pass'] !== '';

    $php = "<?php\n// Gerado automaticamente pelo Disparador HTML. NÃO versionar.\nreturn "
        . var_export($cfg, true) . ";\n";

    $tmp = MAILER_CONFIG_FILE . '.tmp';
    if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, MAILER_CONFIG_FILE)) {
        throw new RuntimeException('Não foi possível gravar data/config.php.');
    }
    @chmod(MAILER_CONFIG_FILE, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(MAILER_CONFIG_FILE, true);
    }
}

function mailer_delete_saved_config(): void
{
    if (is_file(MAILER_CONFIG_FILE)) {
        unlink(MAILER_CONFIG_FILE);
    }
}

/* -------------------------------------------------------------------------
 * Envio
 * ---------------------------------------------------------------------- */

/**
 * Envia um e-mail HTML para um único destinatário.
 *
 * @return array{engine:string, response:string, transcript:string[]}
 * @throws MailerException
 */
function mailer_send(array $cfg, string $to, string $subject, string $html): array
{
    $to      = mailer_clean_line($to);
    $subject = mailer_clean_line($subject);

    if (!mailer_validate_email($to)) {
        throw new MailerException('Endereço de destino inválido.');
    }
    if ($subject === '') {
        throw new MailerException('Informe o assunto.');
    }
    if (trim($html) === '') {
        throw new MailerException('O conteúdo HTML está vazio.');
    }

    $engine = $cfg['engine'] ?? 'auto';
    if ($engine === 'auto') {
        $engine = mailer_phpmailer_available() ? 'phpmailer' : 'native';
    }
    if ($engine === 'phpmailer' && !mailer_phpmailer_available()) {
        throw new MailerException('PHPMailer não está instalado (rode "composer install") — use o motor nativo.');
    }

    return $engine === 'phpmailer'
        ? mailer_send_phpmailer($cfg, $to, $subject, $html)
        : mailer_send_native($cfg, $to, $subject, $html);
}

function mailer_send_native(array $cfg, string $to, string $subject, string $html): array
{
    $client = new NativeSmtpClient($cfg);
    try {
        $client->connect();
        $message  = MimeMessage::build($cfg, $to, $subject, $html);
        $response = $client->send($cfg['from_email'], $to, $message);
        $client->quit();
        return ['engine' => 'native', 'response' => $response, 'transcript' => $client->transcript()];
    } catch (Throwable $e) {
        $client->close();
        throw new MailerException($e->getMessage(), $client->transcript());
    }
}

function mailer_send_phpmailer(array $cfg, string $to, string $subject, string $html): array
{
    $class = 'PHPMailer\\PHPMailer\\PHPMailer';
    /** @var \PHPMailer\PHPMailer\PHPMailer $m */
    $m = new $class(true);
    $transcript = [];

    try {
        $m->isSMTP();
        $m->Host       = $cfg['smtp_host'];
        $m->Port       = (int) $cfg['smtp_port'];
        $m->SMTPAuth   = (bool) $cfg['smtp_auth'];
        $m->Username   = $cfg['smtp_user'];
        $m->Password   = $cfg['smtp_pass'];
        $m->Timeout    = 20;
        $m->CharSet    = 'UTF-8';
        $m->Encoding   = 'quoted-printable';
        $m->XMailer    = 'Disparador HTML (PHP)';
        // Debug desligado: os níveis de debug do PHPMailer registram AUTH em base64 (credenciais).
        $m->SMTPDebug  = 0;

        switch ($cfg['smtp_security']) {
            case 'ssl':
                $m->SMTPSecure = $class::ENCRYPTION_SMTPS;
                break;
            case 'tls':
                $m->SMTPSecure = $class::ENCRYPTION_STARTTLS;
                break;
            default:
                $m->SMTPSecure  = '';
                $m->SMTPAutoTLS = false;
        }
        if (!empty($cfg['smtp_insecure'])) {
            $m->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
        }

        $m->setFrom($cfg['from_email'], $cfg['from_name']);
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body    = $html;
        $m->AltBody = MimeMessage::htmlToText($html);
        $m->send();

        return ['engine' => 'phpmailer', 'response' => 'Mensagem aceita pelo servidor.', 'transcript' => $transcript];
    } catch (Throwable $e) {
        $msg = $m->ErrorInfo !== '' ? $m->ErrorInfo : $e->getMessage();
        throw new MailerException($msg, $transcript);
    }
}

/* -------------------------------------------------------------------------
 * Cliente SMTP nativo
 * ---------------------------------------------------------------------- */

final class NativeSmtpClient
{
    /** @var resource|null */
    private $socket = null;
    /** @var array<string,string> */
    private array $caps = [];
    /** @var string[] */
    private array $transcript = [];

    public function __construct(private readonly array $cfg, private readonly int $timeout = 20)
    {
    }

    /** @return string[] */
    public function transcript(): array
    {
        return $this->transcript;
    }

    public function connect(): void
    {
        $host     = $this->cfg['smtp_host'];
        $port     = (int) $this->cfg['smtp_port'];
        $security = $this->cfg['smtp_security'];
        $insecure = !empty($this->cfg['smtp_insecure']);

        $addr   = (str_contains($host, ':') && !str_starts_with($host, '[')) ? "[{$host}]" : $host;
        $remote = ($security === 'ssl' ? 'ssl://' : 'tcp://') . $addr . ':' . $port;

        $context = stream_context_create(['ssl' => [
            'peer_name'         => trim($host, '[]'),
            'SNI_enabled'       => true,
            'verify_peer'       => !$insecure,
            'verify_peer_name'  => !$insecure,
            'allow_self_signed' => $insecure,
            'crypto_method'     => self::cryptoMethod(),
        ]]);

        $this->log("-- Conectando a {$remote}");
        $errno  = 0;
        $errstr = '';
        $socket = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            $detail = $errstr !== '' ? $errstr : (error_get_last()['message'] ?? 'erro desconhecido');
            throw new RuntimeException("Não foi possível conectar a {$host}:{$port} — {$detail}" . ($errno ? " ({$errno})" : ''));
        }
        stream_set_timeout($socket, $this->timeout);
        $this->socket = $socket;

        $this->expect([220]);
        $this->ehlo();

        if ($security === 'tls') {
            if (!isset($this->caps['STARTTLS'])) {
                throw new RuntimeException('O servidor não anuncia STARTTLS. Tente "SSL/SMTPS" (porta 465) ou "Nenhuma".');
            }
            $this->command('STARTTLS', [220]);
            $ok = @stream_socket_enable_crypto($this->socket, true, self::cryptoMethod());
            if ($ok !== true) {
                $err = error_get_last()['message'] ?? 'falha no handshake TLS';
                throw new RuntimeException("Falha ao iniciar TLS: {$err}");
            }
            $this->log('-- TLS ativo');
            $this->ehlo(); // capacidades mudam após STARTTLS
        }

        if (!empty($this->cfg['smtp_auth'])) {
            $this->authenticate();
        }
    }

    /** Envia uma mensagem MIME já montada. Retorna a resposta final do servidor. */
    public function send(string $from, string $to, string $message): string
    {
        $this->command("MAIL FROM:<{$from}>", [250]);
        $this->command("RCPT TO:<{$to}>", [250, 251]);
        $this->command('DATA', [354]);

        // Normaliza para CRLF e aplica dot-stuffing (RFC 5321 §4.5.2).
        $message = preg_replace('/\r\n|\r|\n/', "\r\n", $message);
        $message = preg_replace('/^\./m', '..', $message);
        if (!str_ends_with($message, "\r\n")) {
            $message .= "\r\n";
        }
        $this->write($message . ".\r\n", sprintf('<conteúdo da mensagem: %s bytes>', number_format(strlen($message), 0, ',', '.')));
        [, $text] = $this->expect([250]);
        return $text;
    }

    public function quit(): void
    {
        if ($this->socket) {
            try {
                $this->command('QUIT', [221]);
            } catch (Throwable) {
                // ignorado — a mensagem já foi aceita
            }
        }
        $this->close();
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
        $this->socket = null;
    }

    private function ehlo(): void
    {
        $name = self::localHostname();
        $this->write("EHLO {$name}\r\n");
        [$code, , $lines] = $this->read();
        if ($code !== 250) {
            $this->command("HELO {$name}", [250]);
            $this->caps = [];
            return;
        }
        $this->caps = [];
        foreach (array_slice($lines, 1) as $line) {
            $ext = substr($line, 4);
            $parts = preg_split('/[ =]/', $ext, 2);
            $this->caps[strtoupper($parts[0])] = strtoupper($parts[1] ?? '');
        }
    }

    private function authenticate(): void
    {
        $user = (string) $this->cfg['smtp_user'];
        $pass = (string) $this->cfg['smtp_pass'];
        $mechs = isset($this->caps['AUTH']) ? preg_split('/\s+/', trim($this->caps['AUTH'])) : [];

        if ($mechs === [] || in_array('LOGIN', $mechs, true)) {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($user), [334], '<usuário (base64)>');
            $this->command(base64_encode($pass), [235], '<senha oculta>');
            return;
        }
        if (in_array('PLAIN', $mechs, true)) {
            $this->command('AUTH PLAIN ' . base64_encode("\0{$user}\0{$pass}"), [235], 'AUTH PLAIN <credenciais ocultas>');
            return;
        }
        throw new RuntimeException('O servidor não suporta AUTH LOGIN/PLAIN (mecanismos: ' . implode(', ', $mechs) . ').');
    }

    /** @return array{0:int,1:string,2:string[]} */
    private function command(string $cmd, array $expected, ?string $logAs = null): array
    {
        $this->write($cmd . "\r\n", $logAs);
        return $this->expect($expected);
    }

    /** @return array{0:int,1:string,2:string[]} */
    private function expect(array $expected): array
    {
        $response = $this->read();
        if (!in_array($response[0], $expected, true)) {
            throw new RuntimeException("Servidor SMTP respondeu {$response[0]}: {$response[1]}");
        }
        return $response;
    }

    /** @return array{0:int,1:string,2:string[]} */
    private function read(): array
    {
        $lines = [];
        while (true) {
            $line = fgets($this->socket);
            if ($line === false) {
                $meta = stream_get_meta_data($this->socket);
                throw new RuntimeException(!empty($meta['timed_out'])
                    ? 'Tempo esgotado aguardando resposta do servidor SMTP.'
                    : 'Conexão encerrada pelo servidor SMTP.');
            }
            $line = rtrim($line, "\r\n");
            $this->log('S: ' . $line);
            $lines[] = $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr((string) end($lines), 0, 3);
        $text = implode(' ', array_map(static fn ($l) => trim(substr($l, 4)), $lines));
        return [$code, $text, $lines];
    }

    private function write(string $data, ?string $logAs = null): void
    {
        if (!$this->socket) {
            throw new RuntimeException('Sem conexão com o servidor SMTP.');
        }
        $this->log('C: ' . ($logAs ?? rtrim($data, "\r\n")));
        $len = strlen($data);
        $written = 0;
        while ($written < $len) {
            $n = @fwrite($this->socket, substr($data, $written, 65536));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Falha ao escrever no socket SMTP.');
            }
            $written += $n;
        }
    }

    private function log(string $line): void
    {
        if (count($this->transcript) < 300) {
            $this->transcript[] = $line;
        }
    }

    private static function cryptoMethod(): int
    {
        $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
            $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        }
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }
        return $method;
    }

    private static function localHostname(): string
    {
        $name = (string) gethostname();
        return preg_match('/^[A-Za-z0-9.\-]+\.[A-Za-z0-9\-]+$/', $name) ? $name : 'localhost.localdomain';
    }
}

/* -------------------------------------------------------------------------
 * Montagem MIME (multipart/alternative: texto + HTML, UTF-8, quoted-printable)
 * ---------------------------------------------------------------------- */

final class MimeMessage
{
    public static function build(array $cfg, string $to, string $subject, string $html): string
    {
        $boundary = 'b1_' . bin2hex(random_bytes(12));
        $domain   = substr(strrchr($cfg['from_email'], '@') ?: '@localhost', 1);

        $from = $cfg['from_name'] !== ''
            ? self::encodeHeader($cfg['from_name']) . " <{$cfg['from_email']}>"
            : $cfg['from_email'];

        $headers = [
            'Date: ' . date('r'),
            'From: ' . $from,
            'To: ' . $to,
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'X-Mailer: Disparador HTML (PHP puro)',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $html = self::crlf($html);
        $text = self::crlf(self::htmlToText($html));

        return implode("\r\n", $headers) . "\r\n\r\n"
            . "This is a multi-part message in MIME format.\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($text) . "\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($html) . "\r\n\r\n"
            . "--{$boundary}--\r\n";
    }

    /** Codificação RFC 2047 (base64 UTF-8) quando o texto não for ASCII puro. */
    public static function encodeHeader(string $value): string
    {
        if (!preg_match('/[^\x20-\x7E]/', $value)) {
            return $value;
        }
        preg_match_all('/./us', $value, $m);
        $chunks = [];
        $buf = '';
        foreach ($m[0] as $char) {
            if (strlen($buf . $char) > 45) {
                $chunks[] = $buf;
                $buf = '';
            }
            $buf .= $char;
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }
        return implode("\r\n ", array_map(static fn ($c) => '=?UTF-8?B?' . base64_encode($c) . '?=', $chunks));
    }

    /** Gera a versão texto puro do HTML (alternativa para clientes sem HTML / filtros antispam). */
    public static function htmlToText(string $html): string
    {
        $t = preg_replace('/\r\n|\r/', "\n", $html) ?? $html;
        $t = preg_replace('#<(head|style|script|title)\b[^>]*>.*?</\1>#is', '', $t) ?? $t;
        $t = preg_replace_callback(
            '#<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
            static function (array $m): string {
                $label = trim(strip_tags($m[3]));
                $href  = trim($m[2]);
                return ($label === '' || $label === $href || str_starts_with($href, 'mailto:')) ? ($label ?: $href) : "{$label} ({$href})";
            },
            $t
        ) ?? $t;
        $t = preg_replace('#<br\s*/?>#i', "\n", $t) ?? $t;
        $t = preg_replace('#</(p|div|h[1-6]|tr|table|li|blockquote)>#i', "\n\n", $t) ?? $t;
        $t = preg_replace('#<li\b[^>]*>#i', '- ', $t) ?? $t;
        $t = preg_replace('#<hr\b[^>]*>#i', "\n----------\n", $t) ?? $t;
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $t) ?? $t;
        $t = preg_replace('/ *\n */', "\n", $t) ?? $t;
        $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
        return trim($t);
    }

    private static function crlf(string $s): string
    {
        return preg_replace('/\r\n|\r|\n/', "\r\n", $s) ?? $s;
    }
}
