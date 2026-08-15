<?php

declare(strict_types=1);

function escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Website traffic analytics dashboard">
    <title>Traffic analytics — Simple</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --dashboard-ink: #172033;
            --dashboard-brand: #635bff;
            --dashboard-bg: #f6f7fb;
        }

        body { background: var(--dashboard-bg); color: var(--dashboard-ink); }
        .navbar-brand { font-weight: 800; letter-spacing: -.03em; }
        .dashboard-title { letter-spacing: -.035em; }
        .filter-card, .metric-card, .table-card { border: 0; box-shadow: 0 .75rem 2rem rgba(23, 32, 51, .07); }
        .metric-value { color: var(--dashboard-brand); font-size: 2rem; font-weight: 800; }
        .btn-brand { background: var(--dashboard-brand); border-color: var(--dashboard-brand); color: #fff; }
        .btn-brand:hover, .btn-brand:focus { background: #5149df; border-color: #5149df; color: #fff; }
        .page-path { color: var(--dashboard-ink); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    </style>
</head>
<body>
    <nav class="navbar bg-white border-bottom">
        <div class="container py-2">
            <a class="navbar-brand" href="/dashboard">Simple Analytics</a>
            <span class="text-secondary small">Times shown in UTC</span>
        </div>
    </nav>

    <main class="container py-5">
        <div class="d-flex flex-column flex-lg-row align-items-lg-end justify-content-between gap-3 mb-4">
            <div>
                <p class="text-uppercase text-primary fw-bold small mb-2">Traffic overview</p>
                <h1 class="dashboard-title display-5 fw-bold mb-2">Unique visits by page</h1>
                <p class="text-secondary mb-0">Each browser is counted once per page within the selected period.</p>
            </div>
            <div class="metric-card card rounded-4 px-4 py-3">
                <span class="text-secondary small">Unique page visits</span>
                <span class="metric-value"><?= escape($uniquePageVisits) ?></span>
            </div>
        </div>

        <section class="filter-card card rounded-4 mb-4">
            <div class="card-body p-4">
                <form method="get" action="/dashboard" class="row g-3 align-items-end">
                    <div class="col-lg-4">
                        <label for="client_id" class="form-label fw-semibold">Client</label>
                        <select class="form-select" id="client_id" name="client_id">
                            <option value="">All clients</option>
                            <?php foreach ($clients as $client): ?>
                                <option
                                    value="<?= escape($client['id']) ?>"
                                    <?= $selectedClientId === (int) $client['id'] ? 'selected' : '' ?>
                                ><?= escape($client['name']) ?> — <?= escape($client['domain']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="start_date" class="form-label fw-semibold">Start date</label>
                        <input class="form-control" type="date" id="start_date" name="start_date" value="<?= escape($startValue) ?>" required>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="end_date" class="form-label fw-semibold">End date</label>
                        <input class="form-control" type="date" id="end_date" name="end_date" value="<?= escape($endValue) ?>" required>
                    </div>
                    <div class="col-lg-2 d-grid">
                        <button class="btn btn-brand" type="submit">Apply filters</button>
                    </div>
                </form>
            </div>
        </section>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <p class="fw-semibold mb-1">Please correct the filters:</p>
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= escape($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <section class="table-card card rounded-4 overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="px-4 py-3" scope="col">Client</th>
                            <th class="px-4 py-3" scope="col">Page</th>
                            <th class="px-4 py-3 text-end" scope="col">Unique visitors</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows === []): ?>
                            <tr>
                                <td class="text-center text-secondary px-4 py-5" colspan="3">
                                    No page views were recorded for this selection.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td class="px-4 py-3">
                                        <span class="fw-semibold d-block"><?= escape($row['clientName']) ?></span>
                                        <span class="text-secondary small"><?= escape($row['domain']) ?></span>
                                    </td>
                                    <td class="px-4 py-3"><span class="page-path"><?= escape($row['pagePath']) ?></span></td>
                                    <td class="px-4 py-3 text-end fw-bold fs-5"><?= escape($row['uniqueVisitors']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
