<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalhe da Norma — Gestor de Gabinete</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        .badge-altera       { background-color: #fd7e14; color: #fff; }
        .badge-revoga       { background-color: #dc3545; color: #fff; }
        .badge-acrescenta   { background-color: #17a2b8; color: #fff; }
        .badge-nova_redacao { background-color: #007bff; color: #fff; }
        .badge-modifica     { background-color: #6f42c1; color: #fff; }
        .badge-vigente      { background-color: #28a745; color: #fff; }
        .badge-revogada     { background-color: #dc3545; color: #fff; }
        .campo-label        { font-weight: 600; color: #495057; width: 160px; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../partials/header.php'; ?>

<div class="container mt-4">

    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $baseUrl ?>normas">Normas</a></li>
            <li class="breadcrumb-item active" aria-current="page">
                <?= htmlspecialchars(($norma['tipo'] ?? 'Lei') . ' ' . ($norma['numero'] ?? '') . '/' . ($norma['ano'] ?? '')) ?>
            </li>
        </ol>
    </nav>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="bi bi-file-earmark-text"></i>
                <?= htmlspecialchars(($norma['tipo'] ?? 'Lei') . ' Nº ' . ($norma['numero'] ?? '') . '/' . ($norma['ano'] ?? '')) ?>
            </h5>
            <?php
                $sit = $norma['situacao'] ?? '';
                $sitClass = strtolower(preg_replace('/[^a-zA-Z]/', '', $sit));
            ?>
            <?php if (!empty($sit)): ?>
            <span class="badge badge-<?= htmlspecialchars($sitClass) ?> badge-pill px-3 py-2">
                <?= htmlspecialchars($sit) ?>
            </span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <table class="table table-sm table-borderless mb-0">
                <tbody>
                    <tr>
                        <td class="campo-label">Tipo:</td>
                        <td><?= htmlspecialchars($norma['tipo'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="campo-label">Número:</td>
                        <td><?= htmlspecialchars($norma['numero'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="campo-label">Ano:</td>
                        <td><?= htmlspecialchars($norma['ano'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="campo-label">Data da Norma:</td>
                        <td><?= htmlspecialchars($norma['data_norma'] ?? '') ?></td>
                    </tr>
                    <?php if (!empty($norma['data_publicacao'])): ?>
                    <tr>
                        <td class="campo-label">Data de Publicação:</td>
                        <td><?= htmlspecialchars($norma['data_publicacao']) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td class="campo-label">Situação:</td>
                        <td><?= htmlspecialchars($norma['situacao'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="campo-label">Ementa:</td>
                        <td><?= htmlspecialchars($norma['ementa'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="campo-label">Raspado em:</td>
                        <td class="text-muted small"><?= htmlspecialchars($norma['scraped_at'] ?? '') ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php if (!empty($norma['url_detalhe']) || !empty($norma['url_texto'])): ?>
        <div class="card-footer">
            <?php if (!empty($norma['url_detalhe'])): ?>
            <a href="<?= htmlspecialchars($norma['url_detalhe']) ?>" target="_blank"
               class="btn btn-sm btn-outline-secondary mr-2">
                <i class="bi bi-box-arrow-up-right"></i> Ver no SAPL
            </a>
            <?php endif; ?>
            <?php if (!empty($norma['url_texto'])): ?>
            <a href="<?= htmlspecialchars($norma['url_texto']) ?>" target="_blank"
               class="btn btn-sm btn-outline-primary">
                <i class="bi bi-file-earmark-pdf"></i> Texto Integral
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Referências de modificação -->
    <?php $refs = $norma['referencias_modificacao'] ?? []; ?>
    <?php if (!empty($refs)): ?>
    <div class="card mb-4">
        <div class="card-header">
            <h6 class="mb-0">
                <i class="bi bi-arrow-right-circle text-warning"></i>
                Esta lei modifica <?= count($refs) ?> outra(s) lei(s)
            </h6>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm table-hover mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>Lei alvo</th>
                        <th>Tipo de relação</th>
                        <th>Trecho identificado</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($refs as $ref): ?>
                <?php $relClass = htmlspecialchars($ref['tipo_relacao'] ?? ''); ?>
                <tr>
                    <td class="font-weight-bold">
                        Lei <?= htmlspecialchars($ref['numero_alvo'] ?? '') ?>/<?= htmlspecialchars($ref['ano_alvo'] ?? '') ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $relClass ?>">
                            <?= htmlspecialchars(str_replace('_', ' ', $ref['tipo_relacao'] ?? '')) ?>
                        </span>
                    </td>
                    <td class="small text-muted font-italic">
                        "<?= htmlspecialchars($ref['trecho_original'] ?? '') ?>"
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-light">
        <i class="bi bi-info-circle"></i>
        Nenhuma referência de modificação detectada automaticamente nesta lei.
    </div>
    <?php endif; ?>

    <a href="<?= $baseUrl ?>normas" class="btn btn-secondary">
        <i class="bi bi-arrow-left"></i> Voltar para a lista
    </a>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
<script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
