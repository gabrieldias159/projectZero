<?php
/**
 * LegalScraper: responsável por toda comunicação HTTP com o SAPL.
 * Busca o feed RSS e as páginas de detalhe de cada norma jurídica.
 * Não realiza nenhum parse de conteúdo — só transporte HTTP.
 */
class LegalScraper {
    private string $baseUrl        = 'https://sapl.marilia.sp.leg.br';
    private int    $requestDelayMs = 800;   // delay educado entre requests (ms)
    private int    $timeoutSeconds = 30;

    /**
     * Monta a URL do feed RSS do SAPL com os filtros de data e tipo de norma.
     *
     * @param string $dtInicio  Data inicial no formato DD/MM/YYYY
     * @param string $dtFim     Data final no formato DD/MM/YYYY
     * @param int    $tipNorma  Tipo de norma (1 = Lei)
     */
    public function buildRssUrl(string $dtInicio, string $dtFim, int $tipNorma = 1): string {
        $params = [
            'lst_tip_norma'       => $tipNorma,
            'txt_numero'          => '',
            'txt_ano'             => '',
            'dt_norma'            => $dtInicio,
            'dt_norma2'           => $dtFim,
            'dt_public'           => '',
            'dt_public2'          => '',
            'lst_assunto_norma'   => '',
            'txt_assunto'         => '',
            'lst_tip_situacao_norma' => '',
            'rd_ordenacao'        => 1,
            'incluir'             => '',
            'tipo_norma'          => $tipNorma,
        ];
        return $this->baseUrl . '/generico/RSS2_normas?' . http_build_query($params);
    }

    /**
     * Busca e retorna o XML bruto do feed RSS.
     * Cada item retornado é um array com: title, link, description, pubDate, guid, cod_norma
     *
     * @param string $dtInicio  Data inicial no formato DD/MM/YYYY
     * @param string $dtFim     Data final no formato DD/MM/YYYY
     * @param int    $tipNorma  Tipo de norma (1 = Lei)
     * @return string XML bruto do feed RSS
     */
    public function fetchRssFeedRaw(string $dtInicio, string $dtFim, int $tipNorma = 1): string {
        $url = $this->buildRssUrl($dtInicio, $dtFim, $tipNorma);
        return $this->fetchUrl($url);
    }

    /**
     * Busca a página HTML de detalhe de uma norma pelo cod_norma.
     *
     * @param int $codNorma ID numérico da norma no SAPL
     * @return string HTML bruto da página de detalhe
     */
    public function fetchDetailPage(int $codNorma): string {
        $url = $this->baseUrl . '/norma_juridica/norma_juridica_mostrar_proc?cod_norma=' . $codNorma;
        $html = $this->fetchUrl($url);
        usleep($this->requestDelayMs * 1000);
        return $html;
    }

    /**
     * Busca o texto integral de uma norma (se for HTML, não PDF).
     * Retorna string vazia se a URL aponta para PDF (binário).
     *
     * @param string $url URL do texto integral
     * @return string HTML bruto, ou string vazia para PDF
     */
    public function fetchTextoPage(string $url): string {
        if (empty($url)) {
            return '';
        }
        // Pula PDFs — não temos como extrair texto sem extensão nativa
        $lower = strtolower($url);
        if (str_ends_with($lower, '.pdf') || str_contains($lower, 'pdf')) {
            return '';
        }
        try {
            $html = $this->fetchUrl($url);
            usleep($this->requestDelayMs * 1000);
            return $html;
        } catch (RuntimeException $e) {
            // Falhas em texto integral não são fatais
            return '';
        }
    }

    /**
     * Executa uma requisição HTTP via cURL e retorna o corpo da resposta.
     *
     * @param string $url URL a buscar
     * @return string Corpo da resposta
     * @throws RuntimeException em caso de falha de rede ou HTTP não-2xx
     */
    private function fetchUrl(string $url): string {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; GabineteScraper/1.0; +https://github.com/projectZero)',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '',   // aceita gzip/deflate automaticamente
        ]);

        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException("Erro cURL ao buscar {$url}: {$error}");
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException("HTTP {$httpCode} ao buscar {$url}");
        }

        return $body;
    }
}
