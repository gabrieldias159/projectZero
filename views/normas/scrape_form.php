<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Executar Raspagem — Normas SAPL</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
</head>
<body>
<?php include __DIR__ . '/../partials/header.php'; ?>

<div class="container mt-4" style="max-width:680px">

    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $baseUrl ?>normas">Normas</a></li>
            <li class="breadcrumb-item active">Raspagem</li>
        </ol>
    </nav>

    <h5 class="mb-3"><i class="bi bi-cloud-download"></i> Executar Raspagem de Normas</h5>

    <!-- Resultado da raspagem (exibido após POST) -->
    <?php if (!empty($resultado)): ?>
    <?php if (isset($resultado['erro_fatal'])): ?>
    <div class="alert alert-danger">
        <i class="bi bi-x-circle"></i>
        <strong>Erro fatal na raspagem:</strong><br>
        <?= htmlspecialchars($resultado['erro_fatal']) ?>
    </div>
    <?php else: ?>
    <div class="alert alert-success">
        <i class="bi bi-check-circle"></i>
        <strong>Raspagem concluída!</strong>
        <ul class="mb-0 mt-2">
            <li>Normas encontradas no RSS: <strong><?= (int)$resultado['total_rss'] ?></strong></li>
            <li>Normas novas raspadas: <strong><?= (int)$resultado['novas'] ?></strong></li>
            <li>Erros: <strong><?= (int)$resultado['erros'] ?></strong></li>
            <li>Duração: <strong><?= (int)$resultado['duracao'] ?> s</strong></li>
        </ul>
        <a href="<?= $baseUrl ?>normas" class="btn btn-sm btn-success mt-2">
            <i class="bi bi-eye"></i> Ver consolidação
        </a>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($erro)): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($erro) ?>
    </div>
    <?php endif; ?>

    <!-- Último log -->
    <?php if (!empty($log)): ?>
    <div class="card mb-4">
        <div class="card-header py-2">
            <small class="font-weight-bold text-muted"><i class="bi bi-clock-history"></i> Última execução</small>
        </div>
        <div class="card-body py-2 px-3 small text-muted">
            <div class="row">
                <div class="col-6">
                    <strong>Data:</strong> <?= htmlspecialchars($log['last_run'] ?? '-') ?>
                </div>
                <div class="col-6">
                    <strong>Total raspado:</strong> <?= (int)($log['total_scraped'] ?? 0) ?>
                </div>
                <div class="col-6">
                    <strong>Erros:</strong> <?= (int)($log['total_errors'] ?? 0) ?>
                </div>
                <div class="col-6">
                    <strong>Duração:</strong> <?= (int)($log['duration_seconds'] ?? 0) ?> s
                </div>
                <?php if (!empty($log['last_run_params'])): ?>
                <div class="col-12 mt-1">
                    <strong>Parâmetros:</strong>
                    <?= htmlspecialchars($log['last_run_params']['dt_inicio'] ?? '') ?>
                    até
                    <?= htmlspecialchars($log['last_run_params']['dt_fim'] ?? '') ?>
                    (tipo <?= (int)($log['last_run_params']['tip_norma'] ?? 1) ?>)
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Formulário -->
    <div class="card">
        <div class="card-body">
            <form method="POST" action="<?= $baseUrl ?>normas/scrape" id="form-scrape">
                <div class="form-group">
                    <label for="dt_inicio"><strong>Data inicial</strong></label>
                    <input type="text" class="form-control" id="dt_inicio" name="dt_inicio"
                           placeholder="DD/MM/YYYY" pattern="\d{2}/\d{2}/\d{4}"
                           value="<?= htmlspecialchars($_POST['dt_inicio'] ?? '01/01/' . date('Y')) ?>"
                           required>
                    <small class="form-text text-muted">Formato: DD/MM/YYYY</small>
                </div>
                <div class="form-group">
                    <label for="dt_fim"><strong>Data final</strong></label>
                    <input type="text" class="form-control" id="dt_fim" name="dt_fim"
                           placeholder="DD/MM/YYYY" pattern="\d{2}/\d{2}/\d{4}"
                           value="<?= htmlspecialchars($_POST['dt_fim'] ?? '31/12/' . date('Y')) ?>"
                           required>
                </div>
                <div class="form-group">
                    <label for="tip_norma"><strong>Tipo de Norma</strong></label>
                    <select class="form-control" id="tip_norma" name="tip_norma">
                        <option value="1" <?= (($_POST['tip_norma'] ?? '1') == '1') ? 'selected' : '' ?>>1 — Lei</option>
                        <option value="2" <?= (($_POST['tip_norma'] ?? '') == '2') ? 'selected' : '' ?>>2 — Lei Complementar</option>
                        <option value="3" <?= (($_POST['tip_norma'] ?? '') == '3') ? 'selected' : '' ?>>3 — Decreto</option>
                        <option value="4" <?= (($_POST['tip_norma'] ?? '') == '4') ? 'selected' : '' ?>>4 — Resolução</option>
                    </select>
                </div>

                <div class="alert alert-warning py-2 small">
                    <i class="bi bi-exclamation-triangle"></i>
                    A raspagem acessa o SAPL página por página com intervalo entre requests.
                    Pode levar <strong>vários minutos</strong> dependendo do número de normas.
                    Não feche esta janela durante a execução.
                </div>

                <button type="submit" class="btn btn-primary btn-block" id="btn-raspar">
                    <i class="bi bi-cloud-download"></i> Iniciar Raspagem
                </button>
            </form>
        </div>
    </div>

    <div class="mt-3">
        <p class="text-muted small">
            <i class="bi bi-terminal"></i>
            Para execuções longas, prefira o script de linha de comando:<br>
            <code>php cli/scrape_normas.php 01/01/2026 31/12/2026 1</code>
        </p>
    </div>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
<script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$('#form-scrape').on('submit', function () {
    var btn = $('#btn-raspar');
    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status"></span> Raspando...');
});
</script>
</body>
</html>
