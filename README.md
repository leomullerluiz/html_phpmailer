# Disparador de E-mails HTML (PHP puro)

Aplicação local para redigir, pré-visualizar, testar e disparar e-mails HTML via SMTP.

## Rodar

```bash
php -S localhost:8000
```

Abra http://localhost:8000. Também funciona em XAMPP/Laragon (copie a pasta para `htdocs`/`www`).

Requisitos: PHP 8.1+ com a extensão `openssl` (para TLS/SSL). Nenhuma dependência obrigatória.

## PHPMailer (opcional)

O envio usa um cliente SMTP nativo (sockets, STARTTLS/SSL, AUTH LOGIN/PLAIN).
Se preferir PHPMailer:

```bash
composer require phpmailer/phpmailer
```

Com `vendor/autoload.php` presente, o modo **Automático** passa a usar PHPMailer.
Dá para escolher o motor em *Configuração SMTP → Avançado*.

## Arquivos

| Arquivo      | Função |
|--------------|--------|
| `index.php`  | Interface: config SMTP, editor, preview, teste, lista, log |
| `api.php`    | Endpoint JSON: `send_test`, `send_batch`, `save_config`, `delete_config` |
| `mailer.php` | Envio SMTP (nativo ou PHPMailer) e montagem MIME |
| `data/`      | `config.php` com a configuração salva (ignorado no git, bloqueado via HTTP) |

## Notas

- A configuração é salva em `data/config.php` (um arquivo PHP que só retorna um array, então
  acessar pela URL não expõe nada, inclusive no `php -S`). A senha só é salva se você marcar
  "Salvar a senha junto".
- O rascunho (HTML, assunto, lista) fica no `localStorage` do navegador.
- O disparo envia um destinatário por requisição, respeitando o intervalo configurado,
  com log em tempo real, botão **Parar** e exportação do log em CSV.
- Cada e-mail vai como `multipart/alternative` (HTML + texto gerado automaticamente), UTF-8.
- Gmail/Google Workspace e Outlook exigem *App Password* quando há 2FA.
