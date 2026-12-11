<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

class RuntimeMailerService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * Apply saved Admin Panel SMTP settings to Laravel 13's Symfony SMTP mailer and purge cached transport.
     *
     * @return array<string, string>
     */
    public function configureFromSettings(): array
    {
        $cfg = $this->settingsService->allSettings();

        $host = trim((string) ($cfg['smtp_host'] ?? ''));
        $port = (int) ($cfg['smtp_port'] ?? 587);
        $enc = strtolower(trim((string) ($cfg['smtp_encryption'] ?? 'tls')));
        $username = trim((string) ($cfg['smtp_username'] ?? ''));
        // Strip spaces in case a 16-char Google App Password was pasted with spaces (e.g. "abcd efgh ijkl mnop")
        $password = str_replace(' ', '', trim((string) ($cfg['smtp_password'] ?? '')));

        if ($host !== '' && $host !== 'smtp.mailtrap.io') {
            $scheme = match ($enc) {
                'ssl', 'smtps' => 'smtps',
                default => null, // STARTTLS on port 587 is automatic in Symfony Mailer when scheme is null
            };

            Config::set('mail.default', 'smtp');
            Config::set('mail.mailers.smtp.transport', 'smtp');
            Config::set('mail.mailers.smtp.scheme', $scheme);
            Config::set('mail.mailers.smtp.host', $host);
            Config::set('mail.mailers.smtp.port', $port);
            Config::set('mail.mailers.smtp.username', $username !== '' ? $username : null);
            Config::set('mail.mailers.smtp.password', $password !== '' ? $password : null);
            Config::set('mail.mailers.smtp.timeout', 20);

            // Force Laravel 13 MailManager to discard any cached SMTP transport and rebuild with new credentials
            Mail::purge('smtp');
        }

        if (! empty($cfg['smtp_from_address'])) {
            Config::set('mail.from.address', trim((string) $cfg['smtp_from_address']));
        }
        if (! empty($cfg['smtp_from_name'])) {
            Config::set('mail.from.name', trim((string) $cfg['smtp_from_name']));
        }

        return $cfg;
    }
}
