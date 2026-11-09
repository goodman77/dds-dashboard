<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class Settings extends BaseController
{
    public function index()
    {
        $settings = service('appSettings');

        return view('settings/index', [
            'title'             => 'Settings',
            'lowStockThreshold' => $settings->lowStockThreshold(),
            'isAdmin'           => $this->isAdmin(),
        ]);
    }

    public function update(): RedirectResponse
    {
        $result = service('appSettings')->updateLowStockThreshold($this->request->getPost());

        return redirect()->to('/settings')->with(
            $result['ok'] ? 'success' : 'error',
            $result['message'],
        );
    }

    /**
     * Run pending DB migrations from the browser (for hosts without SSH/Terminal).
     */
    public function migrate(): RedirectResponse
    {
        if (! $this->isAdmin()) {
            return redirect()->to('/settings')->with('error', 'Only admins can run migrations.');
        }

        try {
            $migrate = \Config\Services::migrations();
            $migrate->setNamespace('App');
            $ran = $migrate->latest();

            if ($ran === false) {
                $messages = $migrate->getCliMessages();
                $detail   = is_array($messages) && $messages !== []
                    ? implode(' ', array_map('strval', $messages))
                    : 'No pending migrations (or migrate returned false).';

                return redirect()->to('/settings')->with('success', $detail);
            }

            return redirect()->to('/settings')->with(
                'success',
                'Migrations completed successfully. Database is up to date.',
            );
        } catch (\Throwable $exception) {
            return redirect()->to('/settings')->with(
                'error',
                'Migration failed: ' . $exception->getMessage(),
            );
        }
    }

    /**
     * Clear application cache from the browser (for hosts without SSH/Terminal).
     */
    public function clearCache(): RedirectResponse
    {
        if (! $this->isAdmin()) {
            return redirect()->to('/settings')->with('error', 'Only admins can clear the cache.');
        }

        try {
            cache()->clean();

            return redirect()->to('/settings')->with('success', 'Application cache cleared.');
        } catch (\Throwable $exception) {
            return redirect()->to('/settings')->with(
                'error',
                'Could not clear cache: ' . $exception->getMessage(),
            );
        }
    }

    private function isAdmin(): bool
    {
        if (! auth()->loggedIn()) {
            return false;
        }

        $user = auth()->user();

        return $user !== null && $user->inGroup('admin');
    }
}
