<?php
// Modelo de norma jurídica (lei, decreto, etc.) raspada do SAPL
class NormaJuridica {
    public int    $cod_norma;
    public string $tipo;                    // "Lei", "Lei Complementar", etc.
    public string $numero;                  // "1234"
    public string $ano;                     // "2026"
    public string $data_norma;              // "DD/MM/YYYY"
    public string $data_publicacao;         // "DD/MM/YYYY"
    public string $ementa;                  // Texto descritivo/sumário da lei
    public string $situacao;               // "Vigente", "Revogada", "Não promulgada"
    public string $url_detalhe;            // URL completa da página de detalhe no SAPL
    public string $url_texto;              // URL do texto integral (PDF ou HTML)
    public array  $referencias_modificacao; // Lista de leis que esta lei modifica
    public string $scraped_at;             // Timestamp ISO 8601 da raspagem

    public function __construct() {
        $this->cod_norma              = 0;
        $this->tipo                   = '';
        $this->numero                 = '';
        $this->ano                    = '';
        $this->data_norma             = '';
        $this->data_publicacao        = '';
        $this->ementa                 = '';
        $this->situacao               = '';
        $this->url_detalhe            = '';
        $this->url_texto              = '';
        $this->referencias_modificacao = [];
        $this->scraped_at             = date('c');
    }

    // Converte para array associativo para serialização JSON
    public function toArray(): array {
        return [
            'cod_norma'              => $this->cod_norma,
            'tipo'                   => $this->tipo,
            'numero'                 => $this->numero,
            'ano'                    => $this->ano,
            'data_norma'             => $this->data_norma,
            'data_publicacao'        => $this->data_publicacao,
            'ementa'                 => $this->ementa,
            'situacao'               => $this->situacao,
            'url_detalhe'            => $this->url_detalhe,
            'url_texto'              => $this->url_texto,
            'referencias_modificacao' => $this->referencias_modificacao,
            'scraped_at'             => $this->scraped_at,
        ];
    }

    // Reconstrói a partir de array (leitura do JSON)
    public static function fromArray(array $data): self {
        $n = new self();
        $n->cod_norma              = (int)($data['cod_norma'] ?? 0);
        $n->tipo                   = $data['tipo'] ?? '';
        $n->numero                 = $data['numero'] ?? '';
        $n->ano                    = $data['ano'] ?? '';
        $n->data_norma             = $data['data_norma'] ?? '';
        $n->data_publicacao        = $data['data_publicacao'] ?? '';
        $n->ementa                 = $data['ementa'] ?? '';
        $n->situacao               = $data['situacao'] ?? '';
        $n->url_detalhe            = $data['url_detalhe'] ?? '';
        $n->url_texto              = $data['url_texto'] ?? '';
        $n->referencias_modificacao = $data['referencias_modificacao'] ?? [];
        $n->scraped_at             = $data['scraped_at'] ?? '';
        return $n;
    }

    // Chave única no formato "numero/ano"
    public function chave(): string {
        return $this->numero . '/' . $this->ano;
    }
}
