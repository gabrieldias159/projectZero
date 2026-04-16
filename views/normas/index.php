<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Normas Jurídicas — Modificações Consolidadas</title>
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
        .row-modificacoes   { background-color: #f8f9fa; }
        .filtros-bar        { background: #fff; border-bottom: 1px solid #dee2e6; padding: 0.75rem 0; margin-bottom: 1rem; }
        .stat-card          { border-left: 4px solid #007bff; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../partials/header.php'; ?>

<div class="container-fluid mt-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="bi bi-journal-text"></i> Normas Jurídicas — Modificações Consolidadas</h4>
        <a href="<?= $baseUrl ?>normas/scrape" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-arrow-repeat"></i> Executar Raspagem
        </a>
    </div>

    <!-- Stats -->
    <div class="row mb-4">
        <div class="col-md-3 col-6 mb-2">
            <div class="card stat-card h-100">
                <div class="card-body py-2 px-3">
                    <small class="text-muted d-block">Leis raspadas</small>
                    <strong class="h5"><?= number_format($totalNormas ?? 0) ?></strong>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6 mb-2">
            <div class="card stat-card h-100" style="border-left-color:#fd7e14">
                <div class="card-body py-2 px-3">
                    <small class="text-muted d-block">Leis com modificações</small>
                    <strong class="h5"><?= number_format($comMods ?? 0) ?></strong>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6 mb-2">
            <div class="card stat-card h-100" style="border-left-color:#28a745">
                <div class="card-body py-2 px-3">
                    <small class="text-muted d-block">Última raspagem</small>
                    <strong class="small"><?= htmlspecialchars($log['last_run'] ?? 'Nunca') ?></strong>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6 mb-2">
            <div class="card stat-card h-100" style="border-left-color:#dc3545">
                <div class="card-body py-2 px-3">
                    <small class="text-muted d-block">Erros (última execução)</small>
                    <strong class="h5"><?= (int)($log['total_errors'] ?? 0) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($consolidacao)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle"></i>
        Nenhuma modificação consolidada encontrada.
        <a href="<?= $baseUrl ?>normas/scrape" class="alert-link">Execute a raspagem</a> para coletar as normas do SAPL.
    </div>
    <?php else: ?>

    <!-- Filtros client-side -->
    <div class="filtros-bar sticky-top">
        <div class="row g-2 align-items-center">
            <div class="col-md-4 col-12">
                <input type="text" id="filtro-texto" class="form-control form-control-sm"
                       placeholder="Filtrar por número ou ementa...">
            </div>
            <div class="col-md-2 col-6">
                <select id="filtro-situacao" class="form-control form-control-sm">
                    <option value="">Situação (todas)</option>
                    <option value="Vigente">Vigente</option>
                    <option value="Revogada">Revogada</option>
                </select>
            </div>
            <div class="col-md-2 col-6">
                <select id="filtro-relacao" class="form-control form-control-sm">
                    <option value="">Tipo de relação (todos)</option>
                    <option value="altera">Altera</option>
                    <option value="revoga">Revoga</option>
                    <option value="acrescenta">Acrescenta</option>
                    <option value="nova_redacao">Nova Redação</option>
                    <option value="modifica">Modifica</option>
                </select>
            </div>
            <div class="col-md-2 col-6">
                <span id="contador-resultados" class="text-muted small"></span>
            </div>
        </div>
    </div>

    <!-- Tabela de normas modificadas -->
    <table class="table table-bordered table-hover table-sm" id="tabela-normas">
        <thead class="thead-dark">
            <tr>
                <th style="width:130px">Lei</th>
                <th>Ementa</th>
                <th style="width:90px">Situação</th>
                <th style="width:80px" class="text-center">Modif.</th>
                <th style="width:60px"></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($consolidacao as $chave => $entry): ?>
        <?php
            $situacao   = $entry['situacao'] ?? '';
            $sitClass   = strtolower(preg_replace('/[^a-zA-Z]/', '', $situacao));
            $tiposRel   = array_unique(array_column($entry['modificada_por'] ?? [], 'tipo_relacao'));
            $rowId      = 'mod-' . preg_replace('/[^a-z0-9]/', '-', $chave);
            $ementaTrunc = mb_strlen($entry['ementa'] ?? '') > 120
                ? mb_substr($entry['ementa'], 0, 117) . '...'
                : ($entry['ementa'] ?? '');
        ?>
        <tr class="norma-row"
            data-texto="<?= htmlspecialchars(strtolower(($entry['numero'] ?? '') . ' ' . ($entry['ano'] ?? '') . ' ' . ($entry['ementa'] ?? ''))) ?>"
            data-situacao="<?= htmlspecialchars($situacao) ?>"
            data-relacoes="<?= htmlspecialchars(implode(' ', $tiposRel)) ?>">
            <td>
                <?php if ($entry['cod_norma'] > 0): ?>
                <a href="<?= $baseUrl ?>normas/show?cod=<?= (int)$entry['cod_norma'] ?>"
                   target="_blank" class="font-weight-bold">
                    <?= htmlspecialchars($entry['tipo'] ?? 'Lei') ?>
                    <?= htmlspecialchars($entry['numero'] ?? '') ?>/<?= htmlspecialchars($entry['ano'] ?? '') ?>
                </a>
                <?php else: ?>
                <span class="font-weight-bold text-secondary">
                    Lei <?= htmlspecialchars($entry['numero'] ?? '') ?>/<?= htmlspecialchars($entry['ano'] ?? '') ?>
                </span>
                <?php endif; ?>
                <?php if (!empty($entry['url_detalhe'])): ?>
                <a href="<?= htmlspecialchars($entry['url_detalhe']) ?>" target="_blank"
                   class="ml-1 text-secondary" title="Ver no SAPL"><i class="bi bi-box-arrow-up-right" style="font-size:.7rem"></i></a>
                <?php endif; ?>
            </td>
            <td class="small text-muted" title="<?= htmlspecialchars($entry['ementa'] ?? '') ?>">
                <?= htmlspecialchars($ementaTrunc) ?>
            </td>
            <td>
                <?php if (!empty($situacao)): ?>
                <span class="badge badge-<?= htmlspecialchars($sitClass) ?>">
                    <?= htmlspecialchars($situacao) ?>
                </span>
                <?php endif; ?>
            </td>
            <td class="text-center">
                <span class="badge badge-secondary"><?= (int)$entry['total_modificacoes'] ?></span>
            </td>
            <td class="text-center">
                <button class="btn btn-sm btn-outline-secondary btn-toggle"
                        data-target="#<?= $rowId ?>"
                        title="Ver modificações">
                    <i class="bi bi-chevron-down"></i>
                </button>
            </td>
        </tr>
        <!-- Linha expandível com modificadoras -->
        <tr id="<?= $rowId ?>" class="row-modificacoes" style="display:none">
            <td colspan="5" class="p-0">
                <div class="p-3">
                    <p class="mb-2 font-weight-bold text-dark small">
                        <i class="bi bi-arrow-right-circle"></i>
                        Modificada por <?= count($entry['modificada_por']) ?> lei(s):
                    </p>
                    <table class="table table-sm table-borderless mb-0">
                        <thead>
                            <tr class="text-muted small">
                                <th>Lei modificadora</th>
                                <th>Tipo</th>
                                <th>Data</th>
                                <th>Ementa (trecho)</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($entry['modificada_por'] as $mod): ?>
                        <?php
                            $relClass = htmlspecialchars($mod['tipo_relacao'] ?? '');
                            $modEmenta = mb_strlen($mod['ementa'] ?? '') > 80
                                ? mb_substr($mod['ementa'], 0, 77) . '...'
                                : ($mod['ementa'] ?? '');
                        ?>
                        <tr>
                            <td class="font-weight-bold">
                                <?= htmlspecialchars($mod['tipo'] ?? 'Lei') ?>
                                <?= htmlspecialchars($mod['numero'] ?? '') ?>/<?= htmlspecialchars($mod['ano'] ?? '') ?>
                            </td>
                            <td>
                                <span class="badge badge-<?= $relClass ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $mod['tipo_relacao'] ?? '')) ?>
                                </span>
                            </td>
                            <td class="small text-nowrap"><?= htmlspecialchars($mod['data_norma'] ?? '') ?></td>
                            <td class="small text-muted" title="<?= htmlspecialchars($mod['ementa'] ?? '') ?>">
                                <?= htmlspecialchars($modEmenta) ?>
                            </td>
                            <td>
                                <?php if (!empty($mod['url_detalhe'])): ?>
                                <a href="<?= htmlspecialchars($mod['url_detalhe']) ?>"
                                   target="_blank" class="btn btn-sm btn-outline-secondary py-0">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                                <?php endif; ?>
                                <?php if ((int)($mod['cod_norma'] ?? 0) > 0): ?>
                                <a href="<?= $baseUrl ?>normas/show?cod=<?= (int)$mod['cod_norma'] ?>"
                                   class="btn btn-sm btn-outline-primary py-0 ml-1">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <p id="sem-resultados" class="text-muted text-center d-none">
        Nenhuma norma encontrada com os filtros aplicados.
    </p>

    <?php endif; ?>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(function () {
    // Toggle expand/collapse das modificações
    $(document).on('click', '.btn-toggle', function () {
        var target = $($(this).data('target'));
        var icon   = $(this).find('i');
        target.toggle();
        icon.toggleClass('bi-chevron-down bi-chevron-up');
    });

    // Filtros client-side
    function aplicarFiltros() {
        var texto   = $('#filtro-texto').val().toLowerCase().trim();
        var sit     = $('#filtro-situacao').val().toLowerCase();
        var rel     = $('#filtro-relacao').val().toLowerCase();
        var visivel = 0;

        $('#tabela-normas tbody .norma-row').each(function () {
            var $row     = $(this);
            var rowTexto = $row.data('texto') || '';
            var rowSit   = ($row.data('situacao') || '').toLowerCase();
            var rowRels  = ($row.data('relacoes') || '').toLowerCase();
            var detRow   = $row.next('.row-modificacoes');

            var ok = true;
            if (texto && rowTexto.indexOf(texto) === -1) ok = false;
            if (sit   && rowSit.indexOf(sit) === -1)    ok = false;
            if (rel   && rowRels.indexOf(rel) === -1)   ok = false;

            if (ok) {
                $row.show();
                // Fecha a linha de detalhe ao filtrar
                detRow.hide();
                $row.find('.btn-toggle i').removeClass('bi-chevron-up').addClass('bi-chevron-down');
                visivel++;
            } else {
                $row.hide();
                detRow.hide();
            }
        });

        $('#contador-resultados').text(visivel + ' resultado(s)');
        $('#sem-resultados').toggleClass('d-none', visivel > 0);
    }

    $('#filtro-texto, #filtro-situacao, #filtro-relacao').on('input change', aplicarFiltros);

    // Conta inicial
    var total = $('#tabela-normas tbody .norma-row').length;
    $('#contador-resultados').text(total + ' resultado(s)');
});
</script>
</body>
</html>
