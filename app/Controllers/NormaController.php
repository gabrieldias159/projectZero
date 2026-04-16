<?php
require_once __DIR__ . '/../../models/NormaJuridica.php';
require_once __DIR__ . '/../Services/LegalScraper.php';
require_once __DIR__ . '/../Services/LegalTextParser.php';
require_once __DIR__ . '/../Services/ConsolidationService.php';

/**
 * NormaController: gerencia as rotas web do módulo de normas jurídicas.
 * Padrão idêntico ao UserController — sem herança, PHP puro.
 */
class NormaController {
    private string $storageDir;
    private ConsolidationService $consolidation;

    public function __construct() {
        $this->storageDir   = __DIR__ . '/../../storage/normas/';
        $this->consolidation = new ConsolidationService($this->storageDir);
    }

    // -------------------------------------------------------------------------
    // GET /normas — listagem consolidada de modificações
    // -------------------------------------------------------------------------

    public function index(): void {
        $consolidacao = $this->consolidation->loadConsolidation();
        $log          = $this->consolidation->loadLog();
        $totalNormas  = $this->contarNormasTotais();
        $comMods      = count($consolidacao);

        // Filtra apenas entradas com pelo menos uma modificação
        $consolidacao = array_filter($consolidacao, fn($e) => $e['total_modificacoes'] > 0);

        require_once __DIR__ . '/../../views/normas/index.php';
    }

    // -------------------------------------------------------------------------
    // GET /normas/show?cod=XXX — detalhe de uma norma
    // -------------------------------------------------------------------------

    public function show(): void {
        $cod = (int)($_GET['cod'] ?? 0);
        if ($cod <= 0) {
            http_response_code(400);
            echo 'Parâmetro cod inválido.';
            return;
        }

        $norma = $this->buscarNormaPorCod($cod);
        if (!$norma) {
            http_response_code(404);
            require_once __DIR__ . '/../../views/404.php';
            return;
        }

        require_once __DIR__ . '/../../views/normas/show.php';
    }

    // -------------------------------------------------------------------------
    // GET /normas/scrape — formulário de disparo de raspagem
    // -------------------------------------------------------------------------

    public function scrapeForm(): void {
        $log = $this->consolidation->loadLog();
        require_once __DIR__ . '/../../views/normas/scrape_form.php';
    }

    // -------------------------------------------------------------------------
    // POST /normas/scrape — execução da raspagem via web
    // -------------------------------------------------------------------------

    public function scrapeRun(): void {
        set_time_limit(600); // até 10 minutos para raspagem via web

        $dtInicio = trim($_POST['dt_inicio'] ?? '01/01/' . date('Y'));
        $dtFim    = trim($_POST['dt_fim']    ?? '31/12/' . date('Y'));
        $tipNorma = (int)($_POST['tip_norma'] ?? 1);

        // Valida formato das datas
        if (!preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $dtInicio)
            || !preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $dtFim)) {
            http_response_code(400);
            $erro = 'Datas inválidas. Use o formato DD/MM/YYYY.';
            require_once __DIR__ . '/../../views/normas/scrape_form.php';
            return;
        }

        $resultado = $this->executarRaspagem($dtInicio, $dtFim, $tipNorma);

        $log = $this->consolidation->loadLog();
        require_once __DIR__ . '/../../views/normas/scrape_form.php';
    }

    // -------------------------------------------------------------------------
    // GET /normas/api/consolidation — JSON API
    // -------------------------------------------------------------------------

    public function apiConsolidation(): void {
        header('Content-Type: application/json; charset=utf-8');
        $data = $this->consolidation->loadConsolidation();
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // -------------------------------------------------------------------------
    // GET /normas/api/norma?cod=XXX — JSON API
    // -------------------------------------------------------------------------

    public function apiNorma(): void {
        header('Content-Type: application/json; charset=utf-8');
        $cod   = (int)($_GET['cod'] ?? 0);
        $norma = $this->buscarNormaPorCod($cod);
        if (!$norma) {
            http_response_code(404);
            echo json_encode(['error' => 'Norma não encontrada']);
            return;
        }
        echo json_encode($norma, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    /**
     * Busca uma norma nos JSONs de storage pelo cod_norma.
     * Retorna o array da norma ou null se não encontrada.
     */
    private function buscarNormaPorCod(int $cod): ?array {
        $files = glob($this->storageDir . 'normas_*.json') ?: [];
        foreach ($files as $file) {
            $raw  = file_get_contents($file);
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                continue;
            }
            foreach ($data as $n) {
                if ((int)($n['cod_norma'] ?? 0) === $cod) {
                    return $n;
                }
            }
        }
        return null;
    }

    /**
     * Conta o total de normas em todos os arquivos normas_YYYY.json.
     */
    private function contarNormasTotais(): int {
        $total = 0;
        $files = glob($this->storageDir . 'normas_*.json') ?: [];
        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true);
            if (is_array($data)) {
                $total += count($data);
            }
        }
        return $total;
    }

    /**
     * Executa o fluxo completo de raspagem e retorna array de resultado.
     */
    private function executarRaspagem(string $dtInicio, string $dtFim, int $tipNorma): array {
        $scraper  = new LegalScraper();
        $parser   = new LegalTextParser();
        $inicio   = time();
        $erros    = [];
        $novas    = 0;

        // Determina o ano pelo dt_inicio (para nomear o arquivo)
        $ano = substr($dtInicio, -4);

        // Carrega normas já existentes para evitar re-raspagem
        $existentes = $this->consolidation->loadNormasByYear($ano);
        $codsExistentes = array_flip(array_column($existentes, 'cod_norma'));

        // Busca feed RSS
        try {
            $xmlBruto = $scraper->fetchRssFeedRaw($dtInicio, $dtFim, $tipNorma);
            $itens    = $parser->parseRss($xmlBruto);
        } catch (RuntimeException $e) {
            return ['erro_fatal' => $e->getMessage()];
        }

        $normasNovas = [];

        foreach ($itens as $item) {
            $cod = (int)($item['cod_norma'] ?? 0);
            if ($cod <= 0 || isset($codsExistentes[$cod])) {
                continue;
            }

            try {
                // Busca e parseia página de detalhe
                $htmlDetalhe = $scraper->fetchDetailPage($cod);
                $normaObj    = $parser->parseDetailPage($htmlDetalhe, $cod);

                // Preenche campos que o RSS já trouxe (mais confiáveis para ementa)
                if (empty($normaObj->ementa) && !empty($item['ementa'])) {
                    $normaObj->ementa = $item['ementa'];
                    // Re-extrai modificações da ementa RSS se necessário
                    if (empty($normaObj->referencias_modificacao)) {
                        $normaObj->referencias_modificacao = $parser->extractModificacoes($item['ementa']);
                    }
                }

                // Texto integral (HTML apenas)
                if (!empty($normaObj->url_texto)) {
                    $htmlTexto = $scraper->fetchTextoPage($normaObj->url_texto);
                    if (!empty($htmlTexto)) {
                        $maisRefs = $parser->extractModificacoes($htmlTexto);
                        // Mescla sem duplicatas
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

            } catch (RuntimeException $e) {
                $erros[] = [
                    'cod_norma' => $cod,
                    'error'     => $e->getMessage(),
                    'timestamp' => date('c'),
                ];
            }
        }

        // Salva normas novas e reconstrói consolidação
        if (!empty($normasNovas)) {
            $this->consolidation->saveNormasByYear($normasNovas, $ano);
        }
        $this->consolidation->run();

        $duracao = time() - $inicio;
        $params  = ['dt_inicio' => $dtInicio, 'dt_fim' => $dtFim, 'tip_norma' => $tipNorma];
        $this->consolidation->saveLog($params, count($itens), $erros, $duracao);

        return [
            'total_rss'  => count($itens),
            'novas'      => $novas,
            'erros'      => count($erros),
            'duracao'    => $duracao,
        ];
    }
}
