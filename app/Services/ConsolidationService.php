<?php
require_once __DIR__ . '/../../models/NormaJuridica.php';

/**
 * ConsolidationService: lê os JSONs de normas raspadas e constrói o grafo
 * de modificações — para cada lei-alvo, lista quais leis mais novas a modificaram.
 */
class ConsolidationService {
    private string $storageDir;

    public function __construct(string $storageDir) {
        $this->storageDir = rtrim($storageDir, '/') . '/';
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0755, true);
        }
    }

    // -------------------------------------------------------------------------
    // Leitura de normas
    // -------------------------------------------------------------------------

    /**
     * Carrega todas as normas de todos os arquivos normas_YYYY.json presentes
     * no diretório de storage. Retorna array plano de arrays de norma.
     */
    public function loadAllNormas(): array {
        $all = [];
        $files = glob($this->storageDir . 'normas_*.json');
        if (!$files) {
            return [];
        }
        foreach ($files as $file) {
            $raw = file_get_contents($file);
            if ($raw === false) {
                continue;
            }
            $data = json_decode($raw, true);
            if (is_array($data)) {
                $all = array_merge($all, $data);
            }
        }
        return $all;
    }

    /**
     * Carrega normas de um arquivo específico de ano.
     *
     * @param string $ano Ano no formato YYYY
     */
    public function loadNormasByYear(string $ano): array {
        $file = $this->storageDir . "normas_{$ano}.json";
        if (!file_exists($file)) {
            return [];
        }
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    // -------------------------------------------------------------------------
    // Gravação de normas
    // -------------------------------------------------------------------------

    /**
     * Salva (ou mescla) um array de normas no arquivo do ano correspondente.
     * Atualiza normas existentes por cod_norma; adiciona novas.
     *
     * @param array  $normas Array de arrays de norma (resultado de NormaJuridica::toArray())
     * @param string $ano    Ano no formato YYYY
     */
    public function saveNormasByYear(array $normas, string $ano): void {
        $file     = $this->storageDir . "normas_{$ano}.json";
        $existing = $this->loadNormasByYear($ano);

        // Indexa existentes por cod_norma
        $index = [];
        foreach ($existing as $n) {
            $index[(int)$n['cod_norma']] = $n;
        }
        // Mescla novas / atualizadas
        foreach ($normas as $n) {
            $index[(int)$n['cod_norma']] = $n;
        }

        $this->writeJson($file, array_values($index));
    }

    // -------------------------------------------------------------------------
    // Construção da consolidação
    // -------------------------------------------------------------------------

    /**
     * Constrói o índice de normas keyed por "numero/ano".
     * Normas sem número ou ano válido são ignoradas.
     *
     * @param array $allNormas Array plano de arrays de norma
     * @return array ['numero/ano' => norma_array, ...]
     */
    public function buildNormaIndex(array $allNormas): array {
        $index = [];
        foreach ($allNormas as $n) {
            $num = trim($n['numero'] ?? '');
            $ano = trim($n['ano'] ?? '');
            if ($num === '' || $ano === '') {
                continue;
            }
            $chave = "{$num}/{$ano}";
            // Em caso de duplicata mantém a mais recente (maior cod_norma)
            if (!isset($index[$chave]) || (int)$n['cod_norma'] > (int)$index[$chave]['cod_norma']) {
                $index[$chave] = $n;
            }
        }
        return $index;
    }

    /**
     * Constrói o grafo de modificações.
     *
     * Para cada norma N que possui referências de modificação:
     *   - Para cada referência R (numero_alvo/ano_alvo):
     *       - consolidation[R]['modificada_por'][] = info sobre N
     *
     * Normas-alvo que não foram raspadas são incluídas como entradas
     * parciais (sem ementa, situacao, cod_norma zerado).
     *
     * @param array $normaIndex Índice gerado por buildNormaIndex()
     * @return array Grafo de consolidação keyed por "numero/ano"
     */
    public function buildConsolidation(array $normaIndex): array {
        $consolidation = [];
        $builtAt       = date('c');

        foreach ($normaIndex as $chave => $norma) {
            $refs = $norma['referencias_modificacao'] ?? [];
            if (empty($refs)) {
                continue;
            }

            foreach ($refs as $ref) {
                $numAlvo = trim($ref['numero_alvo'] ?? '');
                $anoAlvo = trim($ref['ano_alvo'] ?? '');
                if ($numAlvo === '' || $anoAlvo === '') {
                    continue;
                }
                $chaveAlvo = "{$numAlvo}/{$anoAlvo}";

                // Inicializa entrada para a norma-alvo se necessário
                if (!isset($consolidation[$chaveAlvo])) {
                    $dadosAlvo = $normaIndex[$chaveAlvo] ?? [];
                    $consolidation[$chaveAlvo] = [
                        'chave'             => $chaveAlvo,
                        'numero'            => $numAlvo,
                        'ano'               => $anoAlvo,
                        'cod_norma'         => (int)($dadosAlvo['cod_norma'] ?? 0),
                        'tipo'              => $dadosAlvo['tipo'] ?? '',
                        'ementa'            => $dadosAlvo['ementa'] ?? '',
                        'situacao'          => $dadosAlvo['situacao'] ?? '',
                        'url_detalhe'       => $dadosAlvo['url_detalhe'] ?? '',
                        'modificada_por'    => [],
                        'total_modificacoes' => 0,
                        'built_at'          => $builtAt,
                    ];
                }

                // Adiciona a norma modificadora (sem duplicar)
                $jaAdicionado = false;
                foreach ($consolidation[$chaveAlvo]['modificada_por'] as $existing) {
                    if ((int)$existing['cod_norma'] === (int)$norma['cod_norma']
                        && $existing['tipo_relacao'] === $ref['tipo_relacao']) {
                        $jaAdicionado = true;
                        break;
                    }
                }

                if (!$jaAdicionado) {
                    $consolidation[$chaveAlvo]['modificada_por'][] = [
                        'cod_norma'    => (int)$norma['cod_norma'],
                        'numero'       => $norma['numero'],
                        'ano'          => $norma['ano'],
                        'tipo'         => $norma['tipo'] ?? 'Lei',
                        'tipo_relacao' => $ref['tipo_relacao'],
                        'ementa'       => $norma['ementa'] ?? '',
                        'data_norma'   => $norma['data_norma'] ?? '',
                        'url_detalhe'  => $norma['url_detalhe'] ?? '',
                        'trecho'       => $ref['trecho_original'] ?? '',
                    ];
                    $consolidation[$chaveAlvo]['total_modificacoes']++;
                }
            }
        }

        // Ordena cada lista de modificadores por data (mais recente primeiro)
        foreach ($consolidation as &$entry) {
            usort($entry['modificada_por'], function ($a, $b) {
                return strcmp($b['data_norma'] ?? '', $a['data_norma'] ?? '');
            });
        }
        unset($entry);

        // Ordena o grafo por número de modificações (mais modificadas primeiro)
        uasort($consolidation, fn($a, $b) => $b['total_modificacoes'] <=> $a['total_modificacoes']);

        return $consolidation;
    }

    /**
     * Executa o fluxo completo: lê todas as normas → constrói índice → constrói
     * grafo → salva em consolidation.json.
     *
     * @return array O grafo de consolidação gerado
     */
    public function run(): array {
        $allNormas     = $this->loadAllNormas();
        $normaIndex    = $this->buildNormaIndex($allNormas);
        $consolidation = $this->buildConsolidation($normaIndex);
        $this->saveConsolidation($consolidation);
        return $consolidation;
    }

    // -------------------------------------------------------------------------
    // Persistência da consolidação
    // -------------------------------------------------------------------------

    /**
     * Salva o grafo de consolidação em storage/normas/consolidation.json.
     * Usa escrita atômica (tmp + rename) para evitar JSON corrompido.
     */
    public function saveConsolidation(array $consolidation): void {
        $this->writeJson($this->storageDir . 'consolidation.json', $consolidation);
    }

    /**
     * Carrega o grafo de consolidação do disco.
     * Retorna array vazio se o arquivo não existir.
     */
    public function loadConsolidation(): array {
        $file = $this->storageDir . 'consolidation.json';
        if (!file_exists($file)) {
            return [];
        }
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    // -------------------------------------------------------------------------
    // Log de raspagem
    // -------------------------------------------------------------------------

    /**
     * Salva metadados de uma execução de raspagem.
     */
    public function saveLog(array $params, int $total, array $erros, int $duracao): void {
        $log = [
            'last_run'        => date('c'),
            'last_run_params' => $params,
            'total_scraped'   => $total,
            'total_errors'    => count($erros),
            'errors'          => $erros,
            'duration_seconds' => $duracao,
        ];
        $this->writeJson($this->storageDir . 'scrape_log.json', $log);
    }

    /**
     * Carrega o último log de raspagem.
     */
    public function loadLog(): array {
        $file = $this->storageDir . 'scrape_log.json';
        if (!file_exists($file)) {
            return [];
        }
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    // -------------------------------------------------------------------------
    // Helper de escrita atômica
    // -------------------------------------------------------------------------

    private function writeJson(string $path, mixed $data): void {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp  = $path . '.tmp';
        if (file_put_contents($tmp, $json) === false) {
            throw new RuntimeException("Falha ao escrever arquivo temporário: {$tmp}");
        }
        if (!rename($tmp, $path)) {
            throw new RuntimeException("Falha ao renomear {$tmp} para {$path}");
        }
    }
}
