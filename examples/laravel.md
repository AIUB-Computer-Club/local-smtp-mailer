# Using Localhost SMTP in Laravel

On servers where native PHP `mail()` is disabled, Laravel can route all mail directly through the local server MTA (`127.0.0.1:25`) with zero extra packages.

---

### Method 1: Environment Configuration (`.env`)

In your Laravel project root, simply update your `.env` file:

```env
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=25
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS="noreply@yourdomain.com"
MAIL_FROM_NAME="${APP_NAME}"
```

Then clear your cached configuration:

```bash
php artisan config:clear
```

---

### Method 2: In `config/mail.php`

If you want a dedicated `local_smtp` mailer mail driver in `config/mail.php`:

```php
'mailers' => [
    'local_smtp' => [
        'transport' => 'smtp',
        'host' => env('LOCAL_SMTP_HOST', '127.0.0.1'),
        'port' => env('LOCAL_SMTP_PORT', 25),
        'encryption' => null,
        'username' => null,
        'password' => null,
        'timeout' => 5,
        'local_domain' => env('MAIL_EHLO_DOMAIN'),
    ],
    // ...
],
```

You can now send mail explicitly via:

```php
use Illuminate\Support\Facades\Mail;
use App\Mail\WelcomeEmail;

Mail::mailer('local_smtp')->to($user->email)->send(new WelcomeEmail($user));
```
