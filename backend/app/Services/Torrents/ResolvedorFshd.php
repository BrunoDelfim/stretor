<?php

namespace App\Services\Torrents;

use Illuminate\Support\Facades\Log;

/**
 * Fonte direta pelo site `fshd.link`, endereçável pelo id do TMDB.
 *
 * É a segunda família do passo zero, ao lado do [`ResolvedorVod`]. Ele existe
 * porque o site que a busca aberta alcançou (`vizer.love`) resolve o título
 * pelo próprio `fshd.link`: a ficha dele (`/filme/{tmdb}`) traz o id interno do
 * conteúdo (`CONTENT_INFO`) e os servidores de cada idioma. A API
 * `POST /api/players` transforma esses números num `video_url`, que — seguido —
 * leva ao player final com o áudio em PT-BR declarado na própria URL.
 *
 * ## O que este resolvedor entrega
 *
 * A cadeia fecha no `abyssplayer.com`, cujo player monta a mídia a partir de um
 * `media` **cifrado** (AES), decifrado em runtime pelo bundle do JWPlayer.
 * Reimplementar essa cifra seria frágil e é o que o projeto evita (ver
 * `docs/pendencias.md`). O retorno é a URL do `abyssplayer` — um iframe de
 * player — e a extração do `.mp4`/`.m3u8` fica para o [`ResolvedorEmbed`], que
 * já percorre cadeias conhecidas. Quando o embed não fecha, a fonte é
 * descartada adiante, como qualquer outra que não entrega arquivo.
 */
class ResolvedorFshd
{
    use ConsultaComOrcamento;

    /** Host do catálogo, configurável para acompanhar a rotação do domínio. */
    private const HOST_PADRAO = 'https://fshd.link';

    /** Idioma que a fonte dublada declara. */
    private const IDIOMA_DUBLADO = 'pt-BR';

    /** Teto de cada requisição, em segundos. */
    private const TEMPO_REQUISICAO = 6;

    public function __construct(
        private readonly OrcamentoBusca $orcamento,
        private readonly ClienteHttp $cliente,
    ) {}

    /** O resolvedor está ligado por configuração. */
    public function disponivel(): bool
    {
        return (bool) config('services.torrents.stream_direto_resolver_fshd', true);
    }

    /**
     * Resolve a fonte pelo id do TMDB.
     *
     * Só trata **filme**: a ficha de série do site usa outra rota e ainda não foi
     * verificada contra o acervo real, então série devolve `null` e a busca segue
     * pelos caminhos de sempre.
     *
     * @return array{url: string, idioma: string}|null
     */
    public function resolver(?string $tmdbId, ?int $temporada, ?int $episodio, int $teto): ?array
    {
        $id = trim((string) $tmdbId);

        if (! $this->disponivel() || $id === '' || ! ctype_digit($id) || $teto <= 0) {
            return null;
        }

        if ($temporada !== null && $episodio !== null) {
            return null;
        }

        $host = rtrim((string) config('services.torrents.stream_direto_fshd_host', self::HOST_PADRAO), '/');

        $ficha = $this->cliente->get($host.'/filme/'.$id, [], null, min($teto, self::TEMPO_REQUISICAO));

        if ($ficha === null || ! $ficha->ok()) {
            return null;
        }

        $html = (string) $ficha->body();
        $conteudo = $this->extrairNumero($html, 'CONTENT_INFO');
        $tipo = $this->extrairNumero($html, 'CONTENT_TYPE');

        if ($conteudo === null || $tipo === null) {
            Log::debug('Stream direto: fshd sem identificador na ficha.', ['tmdb_id' => $id]);

            return null;
        }

        $videoId = $this->servidorDublado($html);

        if ($videoId === null) {
            Log::debug('Stream direto: fshd sem servidor dublado.', ['tmdb_id' => $id]);

            return null;
        }

        $url = $this->resolverUrlDoPlayer($host, $conteudo, $tipo, $videoId, $id, $teto);

        if ($url === null) {
            return null;
        }

        /*
         * Só vira fonte o destino que já é **arquivo** (`.mp4`/`.m3u8`). O
         * último degrau do `fshd.link` hoje é o `abyssplayer.com`, que monta a
         * mídia a partir de um `media` cifrado em runtime — uma URL de iframe,
         * não um arquivo. Oferecê-la ao player entregaria uma sessão que morre no
         * `ffprobe`, exatamente o tipo de fonte quebrada que o projeto recusa
         * cadastrar. Quando o destino não é arquivo, devolvemos `null` e a busca
         * segue pelos caminhos de sempre; a cadeia fica pronta para o dia em que
         * um espelho entregar o MP4/HLS direto (ver `docs/pendencias.md`).
         */
        if (! $this->ehArquivo($url)) {
            Log::debug('Stream direto: fshd parou num player (sem arquivo).', [
                'tmdb_id' => $id,
                'destino' => $url,
            ]);

            return null;
        }

        return ['url' => $url, 'idioma' => self::IDIOMA_DUBLADO];
    }

    /** O destino termina numa extensão que o media-service lê como mídia. */
    private function ehArquivo(string $url): bool
    {
        $caminho = strtolower((string) parse_url($url, PHP_URL_PATH));

        foreach (['.mp4', '.m4v', '.webm', '.mkv', '.mov', '.m3u8', '.mpd'] as $extensao) {
            if (str_ends_with($caminho, $extensao)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pede a URL do player e segue o redirecionamento até o `abyssplayer`.
     *
     * A primeira chamada devolve um `video_url` (uma página que redireciona por
     * `window.location.href`); é esse destino que contém o `lang=PT-BR`. Devolve
     * o destino final, não a página intermediária.
     */
    private function resolverUrlDoPlayer(string $host, string $conteudo, string $tipo, string $videoId, string $tmdbId, int $teto): ?string
    {
        $resposta = $this->cliente->post(
            $host.'/api/players',
            ['content_info' => $conteudo, 'content_type' => $tipo, 'video_id' => $videoId],
            null,
            min($teto, self::TEMPO_REQUISICAO),
            ['Origin' => $host, 'X-Requested-With' => 'XMLHttpRequest'],
        );

        if ($resposta === null || ! $resposta->ok()) {
            return null;
        }

        $videoUrl = $resposta->json()['video_url'] ?? null;

        if (! is_string($videoUrl) || $videoUrl === '') {
            Log::debug('Stream direto: fshd não devolveu player.', ['tmdb_id' => $tmdbId]);

            return null;
        }

        $pagina = $this->cliente->get($videoUrl, [], null, min($teto, self::TEMPO_REQUISICAO));

        if ($pagina === null || ! $pagina->ok()) {
            return null;
        }

        return $this->destinoDoRedirecionamento((string) $pagina->body());
    }

    /**
     * O destino do `window.location.href` da página intermediária.
     *
     * A URL do abyss vem com espaços e parênteses nos parâmetros de idioma
     * (`lang=Português (PT-BR)`), então ela é lida crua e devolvida como está —
     * quem a consumir é que decide a codificação.
     */
    private function destinoDoRedirecionamento(string $html): ?string
    {
        if (! preg_match('#window\.location\.href\s*=\s*"([^"]+)"#i', $html, $casamento)) {
            return null;
        }

        $destino = html_entity_decode(trim($casamento[1]));

        return $destino !== '' && str_starts_with($destino, 'http') ? $destino : null;
    }

    /** Extrai um `NOME = '123'` do HTML (o `CONTENT_INFO`/`CONTENT_TYPE`). */
    private function extrairNumero(string $html, string $nome): ?string
    {
        if (! preg_match("/$nome\s*=\s*['\"]?(\d+)/", $html, $casamento)) {
            return null;
        }

        return $casamento[1];
    }

    /**
     * O `data-id` do primeiro servidor do bloco **dublado** (`data-lang="1"`).
     *
     * O `data-id` do seletor de áudio (1 = dublado, 2 = legendado) **não** é o
     * id do servidor; este último é o número grande (`250728`) que o endpoint
     * `/api/players` espera como `video_id`. Pedir com o id do áudio devolve
     * "Player inexistente".
     */
    private function servidorDublado(string $html): ?string
    {
        if (! preg_match_all('#server-selector"\s+data-id="(\d+)"\s+data-lang="(\d+)"#i', $html, $achados, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($achados as $achado) {
            if ($achado[2] === '1') {
                return $achado[1];
            }
        }

        return null;
    }
}
