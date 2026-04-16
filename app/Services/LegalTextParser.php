<?php
require_once __DIR__ . '/../../models/NormaJuridica.php';

/**
 * LegalTextParser: parse de XML/HTML e extração de referências de modificação.
 * Não realiza nenhuma comunicação HTTP — só interpretação de conteúdo.
 */
class LegalTextParser {

    private string $baseUrl = 'https://sapl.marilia.sp.leg.br';

    // -------------------------------------------------------------------------
    // RSS
    // -------------------------------------------------------------------------

    /**
     * Parseia o XML bruto de um feed RSS do SAPL.
     * Retorna array de itens, cada um com: cod_norma, titulo, link, ementa, data.
     *
     * @param string $xmlContent XML bruto do feed RSS
     * @return array Lista de itens do feed
     */
    public function parseRss(string $xmlContent): array {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlContent, 'SimpleXMLElement', LIBXML_NOCDATA);
        if ($xml === false) {
            $erros = libxml_get_errors();
            libxml_clear_errors();
            $msg = !empty($erros) ? $erros[0]->message : 'desconhecido';
            throw new RuntimeException("Falha ao parsear RSS: {$msg}");
        }
        libxml_clear_errors();

        $items = [];
        foreach ($xml->channel->item as $item) {
            $link     = trim((string)$item->link);
            $codNorma = $this->extractCodNormaFromUrl($link);

            // Título: "Lei Nº 1234/2026 - Ementa..."
            $titulo = trim((string)$item->title);
            // Ementa é a parte após " - "
            $ementa = '';
            if (str_contains($titulo, ' - ')) {
                [, $ementa] = explode(' - ', $titulo, 2);
            }

            $items[] = [
                'cod_norma'   => $codNorma,
                'titulo'      => $titulo,
                'link'        => $link,
                'ementa'      => $ementa,
                'data'        => trim((string)$item->pubDate),
                'description' => trim((string)$item->description),
                'guid'        => trim((string)$item->guid),
            ];
        }
        return $items;
    }

    // -------------------------------------------------------------------------
    // Página de detalhe
    // -------------------------------------------------------------------------

    /**
     * Parseia o HTML da página de detalhe de uma norma no SAPL.
     * Popula e retorna um objeto NormaJuridica.
     *
     * @param string $html     HTML bruto da página de detalhe
     * @param int    $codNorma ID da norma (conhecido pela URL)
     * @return NormaJuridica
     */
    public function parseDetailPage(string $html, int $codNorma): NormaJuridica {
        $norma            = new NormaJuridica();
        $norma->cod_norma = $codNorma;
        $norma->url_detalhe = $this->baseUrl
            . '/norma_juridica/norma_juridica_mostrar_proc?cod_norma=' . $codNorma;

        libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        // O prefixo força interpretação correta do charset UTF-8
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        // --- Metadados via tabela de campos rótulo→valor ---
        $campos = $this->extrairCamposTabela($xpath);

        $norma->tipo            = $campos['tipo'] ?? $campos['Tipo'] ?? '';
        $norma->numero          = $campos['numero'] ?? $campos['Número'] ?? $campos['Numero'] ?? '';
        $norma->ano             = $campos['ano'] ?? $campos['Ano'] ?? '';
        $norma->data_norma      = $campos['data'] ?? $campos['Data'] ?? $campos['Data da Norma'] ?? '';
        $norma->data_publicacao = $campos['data_publicacao'] ?? $campos['Data de Publicação'] ?? $campos['Data Publicação'] ?? '';
        $norma->ementa          = $campos['ementa'] ?? $campos['Ementa'] ?? '';
        $norma->situacao        = $campos['situacao'] ?? $campos['Situação'] ?? $campos['Situacao'] ?? '';

        // Fallback: extrair ano do número se disponível no título da página
        if (empty($norma->ano) && !empty($norma->numero) && str_contains($norma->numero, '/')) {
            [$num, $ano] = explode('/', $norma->numero, 2);
            $norma->numero = trim($num);
            $norma->ano    = trim($ano);
        }

        // --- Link para texto integral ---
        $norma->url_texto = $this->extrairUrlTexto($xpath);

        // --- Referências de modificação a partir da ementa ---
        $norma->referencias_modificacao = $this->extractModificacoes($norma->ementa);

        return $norma;
    }

    // -------------------------------------------------------------------------
    // Extração de referências de modificação
    // -------------------------------------------------------------------------

    /**
     * Extrai referências de modificação de um texto (ementa ou corpo da lei).
     * Detecta: altera, revoga, acrescenta, nova redação, modifica.
     *
     * @param string $text Texto puro ou HTML
     * @return array Lista de ['tipo_relacao', 'numero_alvo', 'ano_alvo', 'trecho_original']
     */
    public function extractModificacoes(string $text): array {
        $plain = $this->normalizeText($text);
        $refs  = [];
        $seen  = [];

        // Padrão 1 — altera / revoga / modifica
        $p1 = '/(altera|revoga|revogam|modifica|modificam)\b[^.]{0,150}'
            . '[Ll]ei\s+(?:[Cc]omplementar\s+)?'
            . '(?:n[°º.oo]?\s*\.?\s*)(\d{1,6})'
            . '[,\/\s]+(?:de\s+\d{1,2}\s+de\s+\w+\s+de\s+)?(\d{4})/u';

        // Padrão 2 — acrescenta / nova redação / dá nova redação
        $p2 = '/(acrescenta|nova\s+reda[cç][aã]o|d[aá]\s+nova\s+reda[cç][aã]o)\b[^.]{0,200}'
            . '[Ll]ei\s+(?:[Cc]omplementar\s+)?'
            . '(?:n[°º.oo]?\s*\.?\s*)(\d{1,6})'
            . '[,\/\s]+(?:de\s+\d{1,2}\s+de\s+\w+\s+de\s+)?(\d{4})/u';

        // Padrão 3 — fica revogada / fica alterada
        $p3 = '/fica\s+(revogad[ao]|alterado?)\b[^.]{0,150}'
            . '[Ll]ei\s+(?:[Cc]omplementar\s+)?'
            . '(?:n[°º.oo]?\s*\.?\s*)(\d{1,6})'
            . '[,\/\s]+(?:de\s+\d{1,2}\s+de\s+\w+\s+de\s+)?(\d{4})/u';

        foreach ([$p1, $p2, $p3] as $pattern) {
            if (preg_match_all($pattern, $plain, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $tipoRel  = mb_strtolower(trim($m[1]));
                    $tipoRel  = $this->normalizarTipoRelacao($tipoRel);
                    $numAlvo  = trim($m[2]);
                    $anoAlvo  = trim($m[3]);

                    $chave = "{$tipoRel}|{$numAlvo}|{$anoAlvo}";
                    if (isset($seen[$chave])) {
                        continue;
                    }
                    $seen[$chave] = true;

                    // Extrai trecho original (até 200 chars ao redor do match)
                    $pos   = mb_strpos($plain, $m[0]);
                    $start = max(0, $pos - 20);
                    $trecho = mb_substr($plain, $start, mb_strlen($m[0]) + 40);

                    $refs[] = [
                        'tipo_relacao'    => $tipoRel,
                        'numero_alvo'     => $numAlvo,
                        'ano_alvo'        => $anoAlvo,
                        'trecho_original' => trim($trecho),
                    ];
                }
            }
        }

        return $refs;
    }

    // -------------------------------------------------------------------------
    // Helpers internos
    // -------------------------------------------------------------------------

    /**
     * Normaliza texto HTML para plain text antes da aplicação dos regex.
     */
    public function normalizeText(string $html): string {
        // Remove tags mantendo quebras de linha como espaços
        $text = preg_replace('/<br\s*\/?>/', ' ', $html);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    /**
     * Extrai cod_norma da query string de uma URL SAPL.
     */
    private function extractCodNormaFromUrl(string $url): int {
        $query = parse_url($url, PHP_URL_QUERY) ?? '';
        parse_str($query, $params);
        return (int)($params['cod_norma'] ?? 0);
    }

    /**
     * Percorre as tabelas do HTML e mapeia rótulos de célula ao valor ao lado.
     * Funciona com diferentes versões do SAPL.
     *
     * @return array Mapa normalizado rótulo => valor
     */
    private function extrairCamposTabela(DOMXPath $xpath): array {
        $campos = [];

        // Estratégia A: busca todas as linhas de tabela e mapeia células par-a-par
        $rows = $xpath->query('//table//tr');
        if ($rows) {
            foreach ($rows as $row) {
                $cells = $xpath->query('.//td', $row);
                if (!$cells || $cells->length < 2) {
                    continue;
                }
                for ($i = 0; $i < $cells->length - 1; $i += 2) {
                    $rotulo = trim($cells->item($i)->textContent ?? '');
                    $valor  = trim($cells->item($i + 1)->textContent ?? '');
                    if ($rotulo !== '') {
                        // Normaliza o rótulo para chave sem acento e minúsculo
                        $chave = $this->normalizarRotulo($rotulo);
                        $campos[$chave]  = $valor;
                        $campos[$rotulo] = $valor; // mantém também o original
                    }
                }
            }
        }

        // Estratégia B: busca células com class que contenha "label" ou "rotulo"
        $labels = $xpath->query('//*[contains(@class,"label") or contains(@class,"rotulo")]');
        if ($labels) {
            foreach ($labels as $label) {
                $rotulo = trim($label->textContent ?? '');
                $next   = $label->nextSibling;
                while ($next && $next->nodeType !== XML_ELEMENT_NODE) {
                    $next = $next->nextSibling;
                }
                if ($next) {
                    $valor  = trim($next->textContent ?? '');
                    $chave  = $this->normalizarRotulo($rotulo);
                    $campos[$chave]  = $campos[$chave] ?? $valor;
                    $campos[$rotulo] = $campos[$rotulo] ?? $valor;
                }
            }
        }

        return $campos;
    }

    /**
     * Encontra a URL do texto integral na página de detalhe.
     */
    private function extrairUrlTexto(DOMXPath $xpath): string {
        // Procura link que contenha "texto" ou "pdf" no href ou no texto visível
        $candidatos = $xpath->query(
            '//a[contains(translate(@href,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"texto")'
            . ' or contains(translate(@href,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),".pdf")'
            . ' or contains(translate(text(),"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"texto integral")'
            . ' or contains(translate(text(),"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"visualizar")'
            . ']'
        );

        if ($candidatos && $candidatos->length > 0) {
            $href = trim($candidatos->item(0)->getAttribute('href'));
            if (!empty($href)) {
                // Torna URL absoluta se necessária
                if (str_starts_with($href, '/')) {
                    return $this->baseUrl . $href;
                }
                if (str_starts_with($href, 'http')) {
                    return $href;
                }
                return $this->baseUrl . '/' . $href;
            }
        }
        return '';
    }

    /**
     * Normaliza um rótulo de campo para chave simples (lowercase, sem acento).
     */
    private function normalizarRotulo(string $rotulo): string {
        $mapa = [
            'Tipo' => 'tipo', 'Número' => 'numero', 'Numero' => 'numero',
            'Ano'  => 'ano',  'Data'   => 'data',   'Situação' => 'situacao',
            'Situacao' => 'situacao', 'Ementa' => 'ementa',
            'Data da Norma' => 'data', 'Data de Publicação' => 'data_publicacao',
            'Data Publicação' => 'data_publicacao',
        ];
        if (isset($mapa[$rotulo])) {
            return $mapa[$rotulo];
        }
        // Fallback: lowercase e remove pontuação
        $lower = mb_strtolower(trim($rotulo), 'UTF-8');
        $lower = preg_replace('/[^a-z0-9_]/', '_', $lower);
        return trim($lower, '_');
    }

    /**
     * Normaliza variações da terminologia de relação legal para termos canônicos.
     */
    private function normalizarTipoRelacao(string $tipo): string {
        if (str_contains($tipo, 'revog')) {
            return 'revoga';
        }
        if (str_contains($tipo, 'altera') || str_contains($tipo, 'alterado') || str_contains($tipo, 'alterada')) {
            return 'altera';
        }
        if (str_contains($tipo, 'modifica')) {
            return 'modifica';
        }
        if (str_contains($tipo, 'acrescenta')) {
            return 'acrescenta';
        }
        if (str_contains($tipo, 'reda')) {
            return 'nova_redacao';
        }
        return $tipo;
    }
}
