<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * One-time / emergency setup endpoints for hosts without SSH.
 * Protected by setup.migrateKey in .env (not by login).
 */
class Setup extends BaseController
{
    public function migrate(): ResponseInterface
    {
        $expected = trim((string) env('setup.migrateKey', ''));
        $provided = trim((string) ($this->request->getGet('key') ?? $this->request->getPost('key') ?? ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return $this->response
                ->setStatusCode(403)
                ->setBody('Forbidden. Set setup.migrateKey in .env and pass ?key=...');
        }

        try {
            $migrate = \Config\Services::migrations();
            $migrate->setNamespace('App');
            $ran = $migrate->latest();

            $messages = $migrate->getCliMessages();
            $detail   = is_array($messages) ? implode("\n", array_map('strval', $messages)) : '';

            $body = $ran === false
                ? "Migrations finished (nothing new or already up to date).\n" . $detail
                : "Migrations completed successfully.\n" . $detail;

            $body .= "\n\nNext: open /login, then Settings → Clear cache. Remove setup.migrateKey from .env when done.";

            return $this->response
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody($body);
        } catch (\Throwable $exception) {
            return $this->response
                ->setStatusCode(500)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Migration failed: ' . $exception->getMessage());
        }
    }
}
