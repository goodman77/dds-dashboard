<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?= $this->renderSection('title') ?> · DDS Dashboard</title>

    <link rel="icon" href="<?= base_url('favicon.ico') ?>" sizes="any">
    <link rel="icon" type="image/png" href="<?= base_url('favicon-32.png') ?>" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= base_url('apple-touch-icon.png') ?>">

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65"
        crossorigin="anonymous"
    >

    <style>
        :root {
            --auth-ink: #212529;
            --auth-muted: #6c757d;
            --auth-card: #ffffff;
            /* Match AdminLTE / Bootstrap primary used inside the app */
            --auth-primary: #0d6efd;
            --auth-primary-hover: #0b5ed7;
            --auth-primary-active: #0a58ca;
        }

        body.auth-body {
            min-height: 100vh;
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: var(--auth-ink);
            background:
                radial-gradient(1200px 600px at 50% -10%, rgba(13, 110, 253, 0.08), transparent 60%),
                linear-gradient(180deg, #f4f5f7 0%, #e8eaee 100%);
        }

        .auth-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2.5rem 1.25rem;
        }

        .auth-panel {
            width: 100%;
            max-width: 420px;
        }

        .auth-brand {
            text-align: center;
            margin-bottom: 1.75rem;
        }

        .auth-brand img {
            display: block;
            margin: 0 auto;
            width: auto;
            height: auto;
            max-width: min(260px, 70vw);
            max-height: 88px;
            object-fit: contain;
        }

        .auth-brand-title {
            margin: 0.85rem 0 0;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--auth-muted);
        }

        .auth-card {
            border: 0;
            border-radius: 0.5rem;
            background: var(--auth-card);
            box-shadow:
                0 1px 2px rgba(33, 37, 41, 0.04),
                0 12px 28px rgba(33, 37, 41, 0.08);
        }

        .auth-card .card-body {
            padding: 2rem 1.75rem 1.75rem;
        }

        .auth-card .card-title {
            margin-bottom: 1.5rem;
            font-size: 1.35rem;
            font-weight: 600;
            text-align: center;
            color: var(--auth-ink);
        }

        .auth-card .btn-primary {
            --bs-btn-color: #fff;
            --bs-btn-bg: var(--auth-primary);
            --bs-btn-border-color: var(--auth-primary);
            --bs-btn-hover-color: #fff;
            --bs-btn-hover-bg: var(--auth-primary-hover);
            --bs-btn-hover-border-color: var(--auth-primary-hover);
            --bs-btn-active-color: #fff;
            --bs-btn-active-bg: var(--auth-primary-active);
            --bs-btn-active-border-color: var(--auth-primary-active);
            --bs-btn-focus-shadow-rgb: 49, 132, 253;
            padding: 0.5rem 0.75rem;
            font-weight: 500;
            border-radius: 0.375rem;
        }

        .auth-card .form-control,
        .auth-card .form-floating > .form-control {
            border-radius: 0.375rem;
        }

        .auth-card .form-floating > .form-control:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }

        .auth-card .form-check-input:checked {
            background-color: var(--auth-primary);
            border-color: var(--auth-primary);
        }

        .auth-card .form-check-input:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }

        .auth-card a {
            color: var(--auth-primary);
            font-weight: 500;
            text-decoration: none;
        }

        .auth-card a:hover {
            color: var(--auth-primary-hover);
            text-decoration: underline;
        }
    </style>

    <?= $this->renderSection('pageStyles') ?>
</head>
<body class="auth-body">
    <main class="auth-shell" role="main">
        <div class="auth-panel">
            <div class="auth-brand">
                <img
                    src="<?= base_url('assets/img/logo.webp') ?>"
                    alt="DDS Dashboard"
                >
                <p class="auth-brand-title">DDS Dashboard</p>
            </div>

            <?= $this->renderSection('main') ?>
        </div>
    </main>

    <?= $this->renderSection('pageScripts') ?>
</body>
</html>
