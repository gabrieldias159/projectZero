#!/usr/bin/env php
<?php
/**
 * CLI: Raspagem de normas jurídicas do SAPL de Marília/SP.
 *
 * Uso:
 *   php cli/scrape_normas.php [dt_inicio] [dt_fim] [tip_norma]
 *
 * Exemplos:
 *   php cli/scrape_normas.php 01/01/2026 31/12/2026 1
 *   php cli/scrape_normas.php 01/01/2025 31/12/2025 2
 *
 * Parâmetros:
 *   dt_inicio  Data inicial no formato DD/MM/YYYY (padrão: 01/01/ano_atual)
 *   dt_fim     Data final   no formato DD/MM/YYYY (padrão: 31/12/ano_atual)
 *   tip_norma  Tipo de norma: 1=Lei (padrão), 2=Lei Complementar, 3=Decreto
 */

if (PHP_SAPI !== 'cli') {
    die("Este script deve ser executado via linha de comando (CLI).\n");
}

define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/models/NormaJuridica.php';
require_once BASE_PATH . '/app/Services/LegalScraper.php';
require_once BASE_PATH . '/app/Services/LegalTextParser.php';
require_once BASE_PATH . '/app/Services/ConsolidationService.php';

// ─── Parâmetros ──────────────────────────────────────────────────────────────
$dtInicio = $argv[1] ?? ('01/01/' . date('Y'));
$dtFim    = $argv[2] ?? ('31/12/' . date('Y'));
$tipNorma = (int)($argv[3] ?? 1);

if (!preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $dtInicio)
    || !preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $dtFim)) {
    fwrite(STDERR, "Erro: datas devem estar no formato DD/MM/YYYY.\n");
    exit(1);
}

// Ano extraído da data inicial (para nomear os arquivos)
$ano = substr($dtInicio, -4);

// ─── Inicialização ───────────────────────────────────────────────────────────
$scraper      = new LegalScraper();
$parser       = new LegalTextParser();
$consolidacao = new ConsolidationService(BASE_PATH . '/storage/normas/');

$inicioClock = time();
$erros       = [];
$novas       = 0;

echo str_repeat('─', 60) . "\n";
echo " Raspagem de Normas Jurídicas — SAPL Marília/SP\n";
echo str_repeat('─', 60) . "\n";
echo " Período   : {$dtInicio} a {$dtFim}\n";
echo " Tipo      : {$tipNorma}\n";
echo " Arquivo   : storage/normas/normas_{$ano}.json\n";
echo str_repeat('─', 60) . "\n\n";

// ─── Feed RSS ────────────────────────────────────────────────────────────────
echo "[" . ts() . "] Buscando feed RSS...\n";
try {
    $xmlBruto = $scraper->fetchRssFeedRaw($dtInicio, $dtFim, $tipNorma);
    $itens    = $parser->parseRss($xmlBruto);
} catch (RuntimeException $e) {
    fwrite(STDERR, "ERRO FATAL ao buscar RSS: " . $e->getMessage() . "\n");
    exit(1);
}

$totalRss = count($itens);
echo "[" . ts() . "] Encontradas {$totalRss} norma(s) no feed RSS.\n\n";

if ($totalRss === 0) {
    echo "Nenhuma norma encontrada para o período. Encerrando.\n";
    exit(0);
}

// ─── Carrega existentes para evitar re-raspagem ───────────────────────────────
$existentes     = $consolidacao->loadNormasByYear($ano);
$codsExistentes = array_flip(array_column($existentes, 'cod_norma'));
$pulados        = 0;

echo "[" . ts() . "] Normas já no storage para {$ano}: " . count($existentes) . "\n\n";

// ─── Raspa cada norma ────────────────────────────────────────────────────────
$normasNovas = [];

foreach ($itens as $idx => $item) {
    $cod = (int)($item['cod_norma'] ?? 0);
    $num = $idx + 1;

    if ($cod <= 0) {
        echo "  [{$num}/{$totalRss}] AVISO: cod_norma inválido, pulando.\n";
        continue;
    }

    if (isset($codsExistentes[$cod])) {
        echo "  [{$num}/{$totalRss}] cod={$cod} — já existe, pulando.\n";
        $pulados++;
        continue;
    }

    echo "  [{$num}/{$totalRss}] Raspando cod_norma={$cod}... ";

    try {
        // Detalhe da norma
        $htmlDetalhe = $scraper->fetchDetailPage($cod);
        $normaObj    = $parser->parseDetailPage($htmlDetalhe, $cod);

        // Preenche ementa do RSS se a página de detalhe não a trouxe
        if (empty($normaObj->ementa) && !empty($item['ementa'])) {
            $normaObj->ementa = $item['ementa'];
            if (empty($normaObj->referencias_modificacao)) {
                $normaObj->referencias_modificacao = $parser->extractModificacoes($item['ementa']);
            }
        }

        // Texto integral (HTML apenas; PDFs são pulados)
        if (!empty($normaObj->url_texto)) {
            $htmlTexto = $scraper->fetchTextoPage($normaObj->url_texto);
            if (!empty($htmlTexto)) {
                $maisRefs   = $parser->extractModificacoes($htmlTexto);
                $chavesSeen = [];
                foreach ($normaObj->referencias_modificacao as $r) {
                    $chavesSeen[$r['tipo_relacao'] . '|' . $r['numero_alvo'] . '|' . $r['ano_alvo']] = true;
                }
                foreach ($maisRefs as $r) {
                    $k = $r['tipo_relacao'] . '|' . $r['numero_alvo'] . '|' . $r['ano_alvo'];
                    if (!isset($chavesSeen[$k])) {
                        $normaObj->referencias_modificacao[] = $r;
                        $chavesSeen[$k] = true;
                    }
                }
            }
        }

        $normasNovas[] = $normaObj->toArray();
        $novas++;

        $qtdRef = count($normaObj->referencias_modificacao);
        echo "OK" . ($qtdRef > 0 ? " [{$qtdRef} ref(s) de modificação]" : '') . "\n";

    } catch (RuntimeException $e) {
        $erros[] = [
            'cod_norma' => $cod,
            'error'     => $e->getMessage(),
            'timestamp' => date('c'),
        ];
        echo "ERRO: " . $e->getMessage() . "\n";
    }
}

// ─── Salva e consolida ───────────────────────────────────────────────────────
echo "\n[" . ts() . "] Salvando {$novas} norma(s) nova(s)...\n";
if (!empty($normasNovas)) {
    $consolidacao->saveNormasByYear($normasNovas, $ano);
}

echo "[" . ts() . "] Construindo consolidação de modificações...\n";
$grafo  = $consolidacao->run();
$comMod = count(array_filter($grafo, fn($e) => ($e['total_modificacoes'] ?? 0) > 0));
echo "[" . ts() . "] Consolidação: {$comMod} lei(s) com modificações detectadas.\n";

// ─── Log ─────────────────────────────────────────────────────────────────────
$duracao = time() - $inicioClock;
$params  = ['dt_inicio' => $dtInicio, 'dt_fim' => $dtFim, 'tip_norma' => $tipNorma];
$consolidacao->saveLog($params, $totalRss, $erros, $duracao);

// ─── Resumo final ────────────────────────────────────────────────────────────
echo "\n" . str_repeat('─', 60) . "\n";
echo " RESUMO\n";
echo str_repeat('─', 60) . "\n";
echo " Total no RSS           : {$totalRss}\n";
echo " Novas raspadas         : {$novas}\n";
echo " Já existiam (puladas)  : {$pulados}\n";
echo " Erros                  : " . count($erros) . "\n";
echo " Leis c/ modificações   : {$comMod}\n";
echo " Duração                : {$duracao}s\n";
echo str_repeat('─', 60) . "\n";

if (!empty($erros)) {
    echo "\nErros registrados:\n";
    foreach ($erros as $e) {
        echo "  cod={$e['cod_norma']} → {$e['error']}\n";
    }
    echo "\n";
}

echo "Arquivos gerados em storage/normas/\n";
echo "Concluído.\n";

// ─── Helper ──────────────────────────────────────────────────────────────────
function ts(): string {
    return date('H:i:s');
}
