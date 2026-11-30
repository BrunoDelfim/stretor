<?php

namespace Tests\Unit;

use App\Services\Torrents\ResolvedorFshd;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * O resolvedor do `fshd.link` é a terceira fonte do passo zero. Ele caminha dois
 * degraus — a ficha (`/filme/{tmdb}`) e a API (`/api/players`) — até a URL do
 * player final. O que esta bateria protege é a **honestidade da última milha**:
 * só vira fonte o destino que é arquivo; um iframe de player devolve `null`.
 *
 * Os valores do HTML (CONTENT_INFO, data-lang) são os do caso real "Obsessão"
 * (TMDB 1339713): o id do áudio (1 = dublado) não é o id do servidor (250728),
 * e confundir os dois fazia a API responder "Player inexistente".
 */
class ResolvedorFshdTest extends TestCase
{
    private function resolvedor(): ResolvedorFshd
    {
        return app(ResolvedorFshd::class);
    }

    /** HTML mínimo com os dados que o resolvedor lê. */
    private function ficha(string $dublado = '250728', string $legendado = '250725'): string
    {
        return "<script>var CONTENT_INFO = '31613'; var CONTENT_TYPE = '1';</script>"
            .'<div class="server-selector" data-id="'.$dublado.'" data-lang="1"></div>'
            .'<div class="server-selector" data-id="'.$legendado.'" data-lang="2"></div>';
    }

    private function paginaDeRedirecionamento(string $destino): string
    {
        return '<script>window.location.href = "'.$destino.'";</script>';
    }

    /** O destino que é arquivo vira fonte, com o idioma dublado. */
    public function test_destino_de_arquivo_vira_fonte_pt_br(): void
    {
        Http::fake([
            'fshd.link/filme/1339713' => Http::response($this->ficha(), 200),
            'fshd.link/api/players' => Http::response(['video_url' => 'https://fshd.link/video/abc'], 200),
            'fshd.link/video/abc' => Http::response($this->paginaDeRedirecionamento('https://cdn.test/filme.mp4'), 200),
        ]);

        $resultado = $this->resolvedor()->resolver('1339713', null, null, 12);

        $this->assertNotNull($resultado);
        $this->assertSame('https://cdn.test/filme.mp4', $resultado['url']);
        $this->assertSame('pt-BR', $resultado['idioma']);
    }

    /** O player cifrado (abyssplayer) não é arquivo: devolve null, não fonte quebrada. */
    public function test_destino_de_player_cifrado_nao_vira_fonte(): void
    {
        Http::fake([
            'fshd.link/filme/1339713' => Http::response($this->ficha(), 200),
            'fshd.link/api/players' => Http::response(['video_url' => 'https://fshd.link/video/abc'], 200),
            'fshd.link/video/abc' => Http::response(
                $this->paginaDeRedirecionamento('https://abyssplayer.com/3itwlPpRS?lang=Português (PT-BR)'),
                200,
            ),
        ]);

        $this->assertNull($this->resolvedor()->resolver('1339713', null, null, 12));
    }

    /** O `video_id` enviado é o do **servidor** dublado, não o do seletor de áudio. */
    public function test_envia_o_id_do_servidor_dublado(): void
    {
        Http::fake([
            'fshd.link/filme/1339713' => Http::response($this->ficha('250728', '250725'), 200),
            'fshd.link/api/players' => Http::response(['video_url' => 'https://fshd.link/video/abc'], 200),
            'fshd.link/video/abc' => Http::response($this->paginaDeRedirecionamento('https://cdn.test/f.mp4'), 200),
        ]);

        $this->resolvedor()->resolver('1339713', null, null, 12);

        Http::assertSent(function ($pedido) {
            return str_contains($pedido->url(), '/api/players')
                && ($pedido->data()['video_id'] ?? null) === '250728'
                && ($pedido->data()['content_info'] ?? null) === '31613';
        });
    }

    /** Série devolve null: a rota de série ainda não foi verificada contra o acervo. */
    public function test_serie_nao_e_tratada(): void
    {
        Http::fake();

        $this->assertNull($this->resolvedor()->resolver('1399', 1, 1, 12));
    }

    /** Sem ficha (404) ou sem id válido, o resolvedor fica em silêncio. */
    public function test_sem_ficha_ou_id_invalido_nao_quebra(): void
    {
        Http::fake(['fshd.link/filme/999' => Http::response('', 404)]);

        $this->assertNull($this->resolvedor()->resolver('999', null, null, 12));
        $this->assertNull($this->resolvedor()->resolver('abc', null, null, 12));
        $this->assertNull($this->resolvedor()->resolver(null, null, null, 12));
    }
}
