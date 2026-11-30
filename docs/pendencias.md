# Pendências conhecidas

Registro do que ficou **em aberto**: comportamento observado, com a evidência que
permite reproduzir, que ainda não tem correção fechada. Não é o diário de bordo
(esse é [`plans/`](../plans/), que guarda o "porquê" das decisões já tomadas) —
aqui só entra o que ainda precisa de ação.

## A análise de um app de terceiro (Android) — API mapeada, assinatura em aberto

**Observado em 2026-11-30.** Analisamos um aplicativo Android de streaming (não
citado no código do projeto, por decisão do próprio autor) que se apresenta como
navegador e executa catálogo próprio. O objetivo era descobrir se a API dele
poderia alimentar o passo zero do stream direto.

**Método (temporário, nada disto permanece no ambiente):** `.xapk` aberto com
`unzip`; APK base extraído; `jadx` 1.5.0 + JRE 21 portáteis em `/tmp`, com
`-Xmx400m` por DEX (o APK tem **13 `classes*.dex`**, ~120 MB — descompilar tudo
de uma vez derruba uma máquina de 8 GB); `androguard` num venv temporário para
ler o `AndroidManifest.xml` binário. O pacote **não** entra no versionamento — o
`.gitignore` cobre a pasta local da análise e `*.apk`, `*.xapk`, `*.dex`.

### O que ficou provado

| Achado | Detalhe |
|---|---|
| Base da API | `https://lumibrowser.vd7au6.com/` (CloudFront). A URL é **dinâmica**: o app faz `GET https://lumibrowser.z8y2.com/error.png` — um arquivo de **texto** cujo conteúdo é a base — e aplica em `RetrofitUrlManager.setGlobalDomain()` |
| Distinção de erro | rota inexistente responde `error1`; rota **existente com validação falhando** responde `system err-or`. Isso confirma que as rotas são reais |
| Interface Retrofit | `pb/m.java`: **tudo `POST` + `@FormUrlEncoded` + `@FieldMap`** |
| Rotas de conteúdo | `/api/search/result`, `/api/search/suggest`, `/api/search/hot_search`, `/api/vod/info_new`, `/api/channel/get_list`, `/api/channel/get_info`, `/api/type/get_list`, `/api/public/init`, `/api/public/get_sys_conf`, `/api/public/login`, `/api/user/info`, `/api/discuss/get_list_new` |
| Autenticação | por **parâmetros de formulário** (`deviceID`, `appID`, `sign`); `IVPatternLayout` (o interceptor de header) é **vazio** — não há header fixo |
| Assinatura (SDK de ads) | `sign = MD5(deviceID + valoresConcatenadosDasChavesOrdenadas + APP_KEY)`, com `APP_KEY` vindo do `<meta-data>` do manifest |
| Chaves do `<meta-data>` | `OKT_SDK_APP_ID=2351`, `OKT_SDK_API=https://sdkapi-ga.biggogo.com` e uma `APP_KEY` de 32 hex (omitida aqui de propósito — o projeto não guarda credencial em documentação) |
| Navegador embutido | **359** ocorrências de `WebViewClient`/`evaluateJavascript` — o "modo streaming" roda sobre WebView |

**O que não fechou.** A tentativa de assinar `/api/public/init` com a regra e a
chave acima devolveu `system err-or` nos quatro endpoints testados: **essa
chave é do SDK de anúncio (`zm`, `biggogo`), não da API de conteúdo**. O
interceptor/assinatura da API de conteúdo está num DEX cujo chamador (`pb.n`) é
ofuscado e não foi localizado sem descompilar o pacote inteiro.

**Custo medido:** 4 DEX descompilados um a um, cada um ~1-2 min com 400 MB de
heap; o ambiente ficou no limite de RAM em todos (o editor do autor chegou a
fechar). Descompilar os 13 exigiria uma máquina com bem mais folga.


## O `vizer.love` / `fshd.link` resolve o título, mas o `abyssplayer` cifra a mídia

**Observado em 2026-11-30, com "Obsessão" (TMDB 1339713).** O `vizer.autos` (a
única fonte do passo zero, em [`ResolvedorVod`](../backend/app/Services/Torrents/ResolvedorVod.php:1))
está **morto** — `Could not resolve host`. O espelho vivo é **`vizer.love`**, e
ele resolve o título: a ficha manda para o player `fshd.link`. A cadeia inteira
foi mapeada e é reproduzível:

```
1. GET  https://fshd.link/filme/{tmdbId}
        → CONTENT_INFO=31613, CONTENT_TYPE=1
          e os servidores por idioma (data-lang="1" = dublado, "2" = legendado)
          → dublado: video_id 250728; legendado: video_id 250725
2. POST https://fshd.link/api/players
        {content_info, content_type, video_id} → { video_url }
3. GET  {video_url}
        → redireciona para https://abyssplayer.com/{slug}
          com ?lang=Português (PT-BR) (+ inglês e espanhol)
```

**Até aqui funciona e o idioma é PT-BR** (dublado e legendado). O
[`ResolvedorFshd`](../backend/app/Services/Torrents/ResolvedorFshd.php:1) já
percorre esses dois degraus e devolve a URL do abyss.

**O que trava.** O `abyssplayer.com` não entrega arquivo: ele publica uma
configuração em base64 cujo campo `media` é **binário cifrado (AES)**, e o
`lite.bundle.js` do JWPlayer o decifra em runtime. A URL é um iframe de player,
não um `.mp4`/`.m3u8`. Por isso o resolvedor **devolve `null` quando o destino
não é arquivo** — oferecer o iframe ao player entregaria uma sessão que morre no
`ffprobe`, o mesmo tipo de fonte quebrada que o projeto recusa cadastrar.

Medido para reproduzir (não muda a conclusão, só documenta o custo):
`/player/list`, `/api/source/{slug}` não existem (404); o FlareSolverr carrega a
página mas é desviado para a home; o `curl` direto recebe o player certo, e o
`media` decodificado do base64 é binário ilegível sem a chave do bundle.

**O que fecharia a ponta:**
- uma URL de `.mp4`/`.m3u8` obtida de um cliente com JS (o `ResolvedorFshd` já
  está pronto para aceitá-la: basta o destino passar em `ehArquivo()`); ou
- a receita do cipher do `abyssplayer` (chave + formato do `media`), que entra
  como cadeia conhecida no [`ResolvedorEmbed`](../backend/app/Services/Torrents/ResolvedorEmbed.php:1).

**Enquanto não houver isso, a fonte do `fshd` fica desligada por honestidade** —
preferir "sem fonte" a "fonte que falha no player". Configurável por
`TORRENTS_STREAM_DIRETO_RESOLVER_FSHD` e `TORRENTS_STREAM_DIRETO_FSHD_HOST`.

## A página certa servia o filme errado — resolvido na data de publicação (JSON-LD)

**Observado em 2026-11-30, com "Obsessão" (TMDB 1339713, 2026).** Ao abrir o
filme, o player tocou **outra obra** — um filme francês de uma casa de campo na
França, irreconhecível. O payload da busca estava correto (`filme_id: 1339713`,
`titulo: "Obsessão"`, `ano: 2026`), e a fonte entregue era do Tokyvideo
(`cdnst80.tokyvideo.com/.../733293`).

**Diagnóstico (com o vídeo na mão).** A página `tokyvideo.com/br/video/733293`
tem `<title>` e `name` **"Obsessão"** — por isso passou na relevância da página.
Mas os frames extraídos do MP4 mostram **outro filme**, e o JSON-LD da própria
página denuncia:

```
name:       "Obsessão"
uploadDate: "2025-05-28"        ← filme de 2026 publicado em 2025 = impossível
duration:   "P0DT1H39M56S"      ← 5.996 s, contra 6.540 s do TMDB
description:"Ao herdar uma casa de campo em ruínas na França…"
```

Era um **filme francês homônimo**. O vídeo estava no **mesmo site** da página,
então a isenção de [`videoRelevanteParaAlgum()`](../backend/app/Services/Torrents/RelevanciaTitulo.php:1)
o aprovava sem olhar o conteúdo — a brecha que este caso fechou.

**Correção.** A **data de publicação** passa a valer: se o JSON-LD declara
`uploadDate`/`datePublished` **anterior ao ano do título**, a página é
descartada. A regra mora em [`paginaPublicadaNoAno()`](../backend/app/Services/Torrents/RelevanciaTitulo.php:1)
e roda em [`ProvedorStreamDireto`](../backend/app/Services/Torrents/ProvedorStreamDireto.php:1)
logo depois da relevância da página, antes de abrir o player.

A **régua é o dia**, não o ano: a data de publicação do vídeo é comparada com
a **data de estreia mais antiga** do título no TMDB (o menor `release_date` entre
países e tipos, que é a primeira exibição — não o lançamento comercial). Um
upload de `2025-05-28` num filme cuja estreia foi `2025-09-06` é anterior à
existência do filme e é recusado; um upload do mesmo dia ou depois passa. A
tolerância é **zero**: um dia antes da estreia já é outro filme. Quando o catálogo
não traz a data completa, a régua cai no **ano** — o vídeo pode ter sido publicado
em qualquer mês daquele ano.

A postura continua **tímida**: página sem JSON-LD ou sem data legível **não** é
condenada. Validado ao vivo com a página real do Tokyvideo (recusa para 2026,
aceita para 2025) e travado por cinco casos em
[`RelevanciaTituloTest`](../backend/tests/Unit/RelevanciaTituloTest.php:1).

**O que continua em aberto:** a regra depende de o site publicar JSON-LD com
data. Um site que sirva o filme errado **sem** JSON-LD ainda passa — não há como
provar a divergência sem analisar o vídeo em si (amostragem de frames e
comparação visual ficam fora do escopo por custo e fragilidade). A **duração**
foi deliberadamente deixada de fora: varia com corte e edição, e recusar por ela
derrubaria fontes boas.

## O `403` com cara de playlist aprovava fonte morta — resolvido no corpo vence o `Content-Type`

**Observado em 2026-11-30, com "Cara-de-Barro" (TMDB 1400940).** O catálogo por id
devolveu uma fonte `direto` com a URL
`vid7102402.hclod.qzz.io/st/_s3_/v00/1400940/playlist.m3u8?md5=…&expires=…`
(o `watchplay.shop`, já documentado em [Integrações](integracoes.md)). O player
parava em `motivo: sem_dados` com
`ffmpeg exited with code 8: Error opening input file`, e recomeçava a procura
por outra fonte em todo título.

**Diagnóstico (com a URL na mão).** O host respondia:

```
HTTP 403 Forbidden
Content-Type: application/vnd.apple.mpegurl     ← tipo de playlist HLS real
corpo: <html><head><title>403 Forbidden</title>…
```

A sonda [`pareceVideo()`](../backend/app/Services/Torrents/ClienteHttp.php:1)
aprovava pelo **`Content-Type`** e retornava antes de olhar o corpo. O `403` não
está em `STATUS_DE_ARQUIVO_MORTO` (é `401/404/410/503`), então caía na leitura de
bytes — que também aprovava pelo cabeçalho. A fonte entrava na lista, dispensava a
cascata e morria no `ffmpeg`.

**Correção.** O **corpo de página vence o `Content-Type`**: se os primeiros bytes
são uma abertura de HTML/XML (`<html`, `<!doctype`, `<head`, `<body`, `<?xml`), a
fonte é recusada, independentemente do tipo anunciado. A regra mora em
[`corpoEhPagina()`](../backend/app/Services/Torrents/ClienteHttp.php:1) e é usada
pelas duas sondas (`pareceVideoServido()` e `arquivoServido()`). A postura
**tímida** continua: `403` **sem corpo** segue aprovado (anti-hotlink não é prova
de morte). Validado ao vivo com a URL do caso — as duas sondas agora devolvem
`false` — e travado por quatro casos em
[`ClienteHttpSondaTest`](../backend/tests/Unit/ClienteHttpSondaTest.php:1)
(`403 + mpegurl + corpo HTML` recusa; `403` sem corpo aprova; playlist real
aprova; MP4 com `ftyp` aprova).

**O que continua em aberto neste caminho:** a fonte do `watchplay.shop` foi
recusada por estar expirada (o `md5` da assinatura não valia mais), não por bug
de leitura. Se o host passar a exigir `Referer`/`Origin`, o `ffmpeg` (que só manda
`User-Agent`) continuará recusado — o alerta certo seria mandar os cabeçalhos de
origem na conversão, não afrouxar a sonda.

## O modal de série parecia esconder temporadas — resolvido no rótulo do seletor

**Observado em 2026-10-30, com o "Dexter" da Home e com "Lupin".** O usuário
abriu o Dexter que estava em alta e o modal ofereceu 1ª e 2ª temporada; esperava
as oito do Dexter clássico. Em Lupin, viu "T1, T2 e T3" e concluiu que a Parte 4
recém-lançada não estava ali.

**Diagnóstico (com os dados na mão).** Nenhum truncamento:

| Título na Home | TMDB | Temporadas |
| --- | --- | --- |
| Dexter: Ressurreição | 259909 | **2** (T1 2025, T2 2026) |
| Dexter (clássico) | 1405 | 8 (2006–2013) — é **outro título**, não estava na lista |
| Lupin | 96677 | **3** — a T1 é "Parte 1 & 2", a T2 é "Parte 3" e a **T3 é a Parte 4** (2026) |

O backend devolvia exatamente o que o TMDB informa (`number_of_seasons` e a lista
completa). O que confundia era a **apresentação**: o balão mostrava só "T3", sem
o nome que o público usa, e a faixa rolava na horizontal — em série longa, as
últimas temporadas ficavam atrás de um scroll que ninguém percebia.

**Correção.** A faixa do
[`SeletorTemporada.vue`](../frontend/src/components/SeletorTemporada.vue:1)
quebra linha (`flex-wrap`) e o botão mostra o nome quando ele acrescenta algo
("T3 Parte 4"), com número, nome, episódios e ano no `title`; nomes genéricos
("Temporada 3") continuam fora do balão. O `temporadas` do
[`SerieModal.vue`](../frontend/src/components/SerieModal.vue:83) usa
`numero_temporadas` como piso e completa a numeração se a lista chegar curta —
defesa para cache antigo ou payload sem a lista, não a causa deste caso. O
contrato do backend está travado em
[`TemporadasDaSerieTest`](../backend/tests/Feature/TemporadasDaSerieTest.php:1)
(os oito do clássico, os nomes do Lupin e o Especiais fora).

## A verificação por episódio prendia a requisição — resolvido na fila

**Observado na abertura de temporadas longas.** Cada episódio custa uma busca
inteira (15 a 40 s); o modal puxava dois por requisição, o navegador desistia em
60 s e a temporada só ficava completa depois de várias aberturas.

**Correção.** `POST /movies/{id}/temporada/{n}/verificar` agora **enfileira**
(`VerificarTemporada`) e responde em ~1 s; o container `queue`
([`queue.sh`](../docker/backend/queue.sh:1)) é quem percorre a temporada. O modal
acompanha pelo `GET` e cai em `?sincrono=1` se o contador parar de cair por três
leituras — fila sem worker não deixa o selo congelado.

## O selo aprovava fonte que não abria — resolvido na prova de bytes

**Observado com packs de temporada e agregadores.** A sondagem de malha mede
peers e tráfego; um pack sem o episódio pedido, ou um CDN que devolve a página de
erro com `200`, passava como "fonte verificada" e falhava só no player.

**Correção.** Na verificação, o media-service agora escolhe o arquivo do episódio
e **lê os primeiros bytes** (`POST /api/media/provar`), com veredito tri-estado:
só recusa definitiva reprova; timeout e `403` de anti-bot mantêm a fonte. Detalhes
em [Integrações](integracoes.md#a-prova-de-bytes-o-selo-só-existe-se-o-vídeo-abrir).

## Escolha de arquivo entrega o filme no lugar do episódio — resolvido no fallback

**Observado nos logs do media-service.** O pack

```
[Anime Time] Attack On Titan (Complete Collection) (S01-S04+OVA+Movies+Junior High)
  [BD] [Dual Audio][1080p][HEVC 10bit x265][AAC][Eng Sub]
```

(132 arquivos) entregou **o mesmo filme** para três episódios diferentes:

| Pedido | Arquivo escolhido |
| --- | --- |
| S01E01 | `Attack On Titan Movies/[Anime Time] Attack on Titan Movie  04 - Chronicle.mkv` |
| S04E01 | idem (`Movie 04 - Chronicle`) |
| S04E28 | idem (`Movie 04 - Chronicle`) |

E o pack `[WF] Shingeki no Kyojin [BD 1080p x265 OPUS][DUAL]` entregou
`[WF] Shingeki no Kyojin - 21 [BD 1080p x265 OPUS][DUAL][53ABD9C7].mkv` para
**S01E01**.

**Diagnóstico.** Nos dois casos o veredito é o **fallback do maior vídeo**: o
[`escolherArquivoDeVideo()`](../media-service/src/services/sessoes.js:1839) não
achou o episódio nas pastas de temporada e caiu no maior arquivo do pacote — que,
num pack grande, é quase sempre um filme (≈2 h contra ≈24 min de um episódio).

**O que já foi feito.** O commit *"fix(busca): pack de anime acha o episodio pela
numeracao absoluta"* passou a casar o episódio pela numeração que corre pela série
inteira (o menor número da pasta da temporada é o episódio 1 dela). Isso cobre o
caso "S04E28 → `... - 87.mkv`", coberto pelo teste
[`escolha-arquivo.test.js`](../media-service/test/escolha-arquivo.test.js).

> **Ressalva importante:** o container do media-service carrega os módulos Node no
> *boot*, então os logs acima podem refletir a versão **anterior** à correção.
> Reconferir ao vivo com esses dois packs antes de tratar como bug aberto.

**O fallback também foi fechado (2026-10-27).** Mesmo com a numeração absoluta, o
caminho "nada casou, pega o maior vídeo" continuava entregando o filme: num pack
grande o maior arquivo é justamente o de `Movies/`. Agora, quando há episódio
pedido, os **extras saem da disputa** antes do fallback —
[`pareceExtra()`](../media-service/src/services/sessoes.js:2080) reconhece as
pastas `Movies/`, `Filmes/`, `Specials/`, `Extras/`, `OVA/`, `Featurettes/` e os
arquivos `NCOP`/`NCED` (abertura e encerramento sem crédito, que ficam na pasta da
temporada). Sobrando episódio, o fallback pega o maior **deles**; só quando o pack
tem apenas extras é que o maior vídeo geral volta a valer, para não recusar a
fonte inteira. Coberto por quatro testes em
[`escolha-arquivo.test.js`](../media-service/test/escolha-arquivo.test.js).

**Se ainda persistir, atacar por aqui:**

1. **O fallback não deveria entregar filme.** Antes de desistir e pegar o maior
   vídeo, excluir os caminhos de extra — `Movies/`, `Filmes/`, `Specials/`,
   `OVA/` — da disputa. Um filme ou especial nunca é a resposta certa de um
   pedido de episódio de temporada, e o maior-vídeo do pacote acaba sendo ele.
2. **Reconhecer melhor a pasta da temporada.** Se o nome da pasta escapa de
   [`segmentoEhDaTemporada()`](../media-service/src/services/sessoes.js:2033), o
   deslocamento da numeração absoluta nunca é calculado e o pack cai no fallback.
   Registrar no log qual pasta foi considerada da temporada ajuda a fechar isso
   quando o pack real estiver em mãos.

## Link direto sem extensão de vídeo — resolvido no media-service

**Observado ao ligar o suporte a `url` dos addons Stremio.** O protocolo permite
que o stream seja um arquivo pronto, e é assim que vários addons entregam vídeo
sem torrent. Até 2026-10-25, o `prepararSessaoDireta()` exigia uma extensão em
`EXTENSOES_DIRETAS` **no caminho** e recusava o resto com `formato_desconhecido`.

Isso virou bloqueio real quando o Pobreflix passou a ser resolvido pelo
StreamTape: o arquivo é servido por
`https://streamtape.com/get_video?id=...&token=...`, e nem esse endereço nem o
redirecionamento final (um caminho de CDN com o nome do filme) terminam em
`.mp4`. Eram 1,6 GB de MP4 recusados por causa do texto do link.

**O que mudou:** o media-service passou a descobrir o formato **pela origem**
quando a URL não declara extensão. A primeira versão fazia isso com um `fetch` de
dois bytes lendo o `Content-Type`; funcionava na máquina de desenvolvimento, mas
**no container o cliente HTTP do Node não alcança os CDNs de embed** — a conexão
TCP abre e o `fetch`/`https.get` morre em `ETIMEDOUT` para `*.tapecontent.net` e
`*.mxcontent.net`, enquanto o FFmpeg lê os mesmos endereços sem dificuldade (ele
faz Happy Eyeballs e tem as opções de reconexão). O efeito era o pior possível: o
backend já tinha confirmado o vídeo, o media-service recusava a fonte com
`formato_desconhecido`, e o player pedia `/fontes` de novo — em laço.

A sonda agora é o **próprio ffprobe** (`format.format_name`), com três
tentativas, porque é a mesma leitura que a conversão fará em seguida: se ele não
abre, o FFmpeg também não abriria. `mov,mp4,...` vira `.mp4`, `matroska,webm`
vira `.mkv`, `hls` vira `.m3u8`. Validado no container: `ffprobe` abriu o
StreamTape (`h264` 720p + `aac`) e a sessão de Lanterns S01E01 foi a **pronto**,
com a playlist publicada.

O que **continua** de fora, e por decisão de produto:

- entrega de serviço pago (`real-debrid.com/d/...`, `alldebrid.com/...`) — o
  Stretor não deve depender de conta de entrega;
- redirecionador de embed e página de player — são páginas, não arquivos; o
  [`ResolvedorEmbed`](../backend/app/Services/Torrents/ResolvedorEmbed.php:1)
  percorre apenas cadeias de receita conhecida.

No addon Stremio, a extensão no caminho **continua** sendo exigida
([`urlDeVideo()`](../backend/app/Services/Torrents/LeituraStreamStremio.php:194)):
ali não há como sondar cada link sem gastar o orçamento da busca, e o addon
entrega o mesmo arquivo em vários mirrors. Quem abre o caminho sem extensão é a
cadeia do scraper, que já provou a relevância da página antes de resolver o
player.

## Os outros servidores do videobox (DoodStream e Byse)

**Observado em 2026-10-25/26, nas páginas reais.** O `pobreflixtv.democrat` declara
quatro servidores dublados para o mesmo título. Dois já são percorridos:

- **StreamTape** (`streamtape.com/e/<id>`) — `get_video` com token em
  concatenação de JavaScript. É o primeiro da fila, e também o espelho que o site
  mais deixa apodrecer: episódios antigos respondem "Video not found!".
- **MixDrop** (`mixdrop.top/e/<id>`) — o endereço sai de um script empacotado
  (`eval(function(p,a,c,k,e,d)...)`), desempacotado no backend, e leva a um
  `mxcontent.net/...mp4?s=...&e=...` com `Range` e faststart. Entrou porque era
  ele que salvava o episódio quando o StreamTape estava morto.

Continuam de fora:

- **DoodStream** (`playmogo.com/e/<id>`). A receita foi decifrada e validada até o
  fim em 2026-10-26: a página publica `pass_md5/<caminho>` e o `token`, o `GET`
  em `/pass_md5/<caminho>` devolve a base do arquivo (num `*.cloudatacdn.com`) e o
  `makePlay()` só concatena 10 caracteres sorteados e `?token=…&expiry=<ms>`. O
  que impede o uso é o **destino**: essa base responde `302` para
  `https://<id>.dood.video/...`, e no container `*.dood.video` resolve para
  **`127.0.0.1`** (bloqueio de DNS do host) — conexão recusada. O `206
  video/mp4` do CDN antes do salto também não traz assinatura de MP4
  (`ftyp`/`moov`/`mdat`) nos primeiros 4 KB, então nem serviria como arquivo.
  Sem alcançar o host final, não há receita que resolva; se o DNS do host deixar
  de bloquear, a receita acima é o mapa.
- **Byse** (`bysebuho.com/e/<id>`) é uma SPA: o HTML tem 1,6 KB e um
  `<script type="module">`, e o vídeo só existe depois de a aplicação chamar a
  API interna.

**Para abrir esses dois**, o desenho é o mesmo: uma receita por host dentro do
[`LeitorVideobox`](../backend/app/Services/Torrents/LeitorVideobox.php:1), sempre
com confirmação por sonda — nunca por posição de token no HTML. Enquanto não
houver receita, o servidor é registrado no log como visto e recusado.

## A descoberta de páginas do TokyVideo não fecha com motor gratuito

**Observado em 2026-10-27.** O TokyVideo tem o episódio dublado de "Donas de Casa
Desesperadas" S01E01 (`/br/video/desperate-housewives-pt-01x01-nicsfilm`), e o
provedor **já extrai** a fonte quando recebe essa página: o MP4 do CDN é aceito
pela isenção de mesmo site e o `ffprobe` do media-service o abre (2.615 s,
`mov,mp4,...`). O que não existe é um caminho **gratuito** até ela:

- SearXNG (o motor do projeto) não devolve a página em nenhum termo testado,
  inclusive `site:tokyvideo.com ...`;
- a busca do próprio site (`POST api.tokyvideo.com/search-videos`): o upload é
  **não listado** — 56 resultados por página, paginando até a 6ª, e nenhum é ele;
  o autocomplete (`search-ajax`) é pior e devolve notícia;
- DuckDuckGo HTML responde `202` (desafio) para o IP do container e o Bing não
  traz o vídeo.

**Não há plano de API paga**: o projeto é 100% gratuito. O suporte ao motor
`brave` continua no código, mas **inerte** — sem chave ele é descartado antes de
qualquer requisição — e não é recomendado.

Para este título o caminho gratuito **já existe** e foi consertado junto: o
`tvpobreflix.com` (e o `verpobreflix.net`) embutem o `plenoflu.com`, e a cadeia
voltou a resolver quando o `Referer` do embed foi corrigido (ver
[integrações](integracoes.md#a-travessia-do-embed--do-iframe-ao-masterm3u8)).
Medido: 31 s, fonte direta pt-BR, áudio `por` e playlist 200.

Se um dia for preciso cobrir um site cuja busca não indexa o acervo, a saída
gratuita é um motor próprio (SearXNG com o Google funcionando) ou um adaptador de
busca do site — nunca uma API paga.

## A descida para o episódio no videobox — resolvida

**Observado em 2026-10-25, resolvido em 2026-10-26.** O
`pobreflixtv.democrat` separa filme (`/filmes/online/...`), série
(`/series/online/...`) e episódio (`/episodios/online/<slug>-<T>x<E>-<id>/`). A
busca devolve a **ficha da série**, e o `playerData` do id da série vem com
`servers_dub` vazio — por isso a série caía na cascata de torrents mesmo tendo
acervo no site.

O caminho é o próprio endpoint do player:
`do=episodesList&id=<série>&season=<temporada>` devolve
`{"episodes":[{"number":"1","url":".../episodios/online/..."}]}`. Quando o
pedido traz temporada e episódio, o [`LeitorVideobox`](../backend/app/Services/Torrents/LeitorVideobox.php:1)
consulta essa lista, escolhe o episódio **pelo número** e recomeça a leitura na
página dele — onde o id é o do episódio e os servidores existem.

Duas guardas: a descida acontece **uma vez** (ficha → episódio; a página do
episódio tem `data-temp`/`data-ep` preenchidos e não desce de novo), e sem
temporada/episódio no pedido a ficha é tratada como qualquer página sem servidor.
Medido no acervo real: "Round 6" S02E02 → fonte direta pt-BR em 14,3 s, sem a
cascata de torrents entrar.

**O que continua em aberto** nesse caminho: a lista é pedida por temporada, e o
`season` é o único parâmetro — se o site mudar a forma da aba (ou passar a paginar
episódios), o leitor devolve `null` e a busca segue para o agregador seguinte. É a
mesma fragilidade de scraping de todo o resto, com sintoma no log
(`Leitor videobox: episódio não encontrado na ficha`).

## O fallback do espelho por id (`redeflixapi.store`) não é consumido

O espelho endereçável por id tem um endpoint de saúde
(`POST /wp-json/api/v1/player-resolve`) que, quando o arquivo principal morre,
responde `mode: embed_fallback` apontando para
`https://redeflixapi.store/filme/{tmdb}`. No diagnóstico da conta expirada do
`nixplay.lat` (2026-10-24), esse host respondia `HTTP 520` — e o próprio espelho
não tinha para onde cair.

O Stretor **não** consome esse fallback: ele devolve uma página de embed, não um
arquivo, e o [`ResolvedorEmbed`](../backend/app/Services/Torrents/ResolvedorEmbed.php:1)
só percorre cadeias de receita conhecida. Se o host voltar, vale reavaliar com
uma sonda manual antes de escrever qualquer cadeia nova.


## O catálogo por id (`playerflix`) — resolvido

**Observado e resolvido em 2026-10-26.** O passo zero só tinha o VOD
(`vizer.autos`): quando ele não tinha o título, a busca voltava para o motor —
justamente o elo que falha no conteúdo raro. O EmbedMovies (`embedmovies.org`)
aponta para `myembed.biz`, que entrega o `playerflix.ink`, um catálogo
**indexado por id do TMDB** (`/inc/Ajax.php?type=tv&id=…&season=…&episode=…`).
Entre os players que ele devolve, o `watchplay.shop` publica o `.m3u8` em texto
puro (`createMyPlayer({url:"…"})` + `MyPlayerAudio="Dublado"`), então não há
ofuscação no caminho final.

Medido no acervo real: filme `969681` e série `93405`/T1E1 → **1 fonte `direto`
em PT-BR em ~4 s**, sessão `pronto`, `idioma_audio: por`, playlist e segmento
200 pelo proxy. Os segmentos mascarados (`0000.css`) passam porque o
media-service já afrouxa a trava de extensão do demuxer. Ver
[integrações](integracoes.md#o-catálogo-por-id-o-playerflix-e-a-receita-do-watchplay).

**O que continua em aberto:** `embedplayer2.xyz`, `embedplayabyss.top` e
`superflixapi.fun` aparecem no catálogo em português e não têm receita — o
SuperFlix, porém, já é consultado pelo [`BuscaAgregadores`]. Receita nova só
entra com sonda provando o arquivo, como manda o passo zero. O
`embed.warezcdn.com` da lista de fontes está morto (o `.net` é domínio à venda).

## O `yt-dlp` como extrator genérico de hosters — avaliado, não integrado

**Observado em 2026-10-26.** O `yt-dlp` instala no Alpine do media-service por
`apk add yt-dlp` (versão 2026.03.17) e resolve o **TokyVideo** até o MP4 direto
com token novo — o que fecharia a ponta de reprodução da pendência de descoberta
acima, se a página fosse descoberta. Testado nos players do catálogo por id
(`embedplayer2.xyz`, `v1.watchplay.shop`, `superflixapi.fun`): todos respondem
`Unsupported URL`, então ele **não** substitui as receitas nativas.

Não foi integrado ainda. Se entrar, o desenho é o mesmo dos outros extractores
do media-service: um endpoint que chama o binário com timeout curto e devolve a
URL resolvida; o custo é ~40 MB na imagem e a versão presa à do Alpine.

## O socorro do FlareSolverr não cabe no canal do stream direto

**Observado em 2026-10-27**, no caso "Donas de Casa Desesperadas" S06E13.

A conta que decide se o socorro vale a pena é
`necessario = maxTimeout + CUSTO_DO_SOCORRO_SEGUNDOS (20)` em
[`ClienteHttp`](../backend/app/Services/Torrents/ClienteHttp.php:1025). Com o
`maxTimeout` de 10 s que a página pede, **necessario = 30 s** — exatamente o
`TORRENTS_STREAM_DIRETO_ORCAMENTO` padrão. Ou seja: qualquer trabalho antes da
primeira página (as buscas dos agregadores levam 1–4 s) deixa o socorro fora do
orçamento. Nos logs do caso: `restante 25, necessario 30` na ficha e `restante 8,
necessario 28` na página do catálogo — nas duas, o socorro foi recusado.

A recusa é o comportamento correto **para páginas que ele resolveria**: uma
chamada que não caiba custa o orçamento inteiro e chega tarde. Mas o número está
preso ao `maxTimeout` pedido, e não ao que resta: com 25 s restantes o socorro
poderia ser chamado com `maxTimeout` de 5 s, que é o que a conta permite. Duas
saídas possíveis, nenhuma aplicada:

- **Adaptar o pedido ao restante** — recusar só abaixo de
  `CUSTO_DO_SOCORRO_SEGUNDOS + 5` e pedir `maxTimeout = restante - 20`.
- **Separar o orçamento do socorro** — reservar ~30 s do canal para a primeira
  página que falhar, em vez de deixar o socorro competir com as seguintes.

Antes de mexer, vale medir: nesta rodada o FlareSolverr **não resolveu** nenhum dos
hosts que bloqueiam. Medição de 2026-10-27, `maxTimeout` de 7 s:

| Host | Resultado | Custo |
| --- | --- | --- |
| `flixie.com.br` | `Error solving the challenge` | 10,4 s |
| `br2.trendcinema.com` | `Error solving the challenge` | 10,2 s |
| `www.ferreirafilmes.com.br` | `Challenge not detected!` (não havia desafio) | 6,0 s |

O `tvpobreflix.top` já tinha falhado antes (5 s e 10 s, 16,4 s e 14,0 s). Ou seja:
no acervo que o stream direto percorre, o socorro **não entrega** — ele só custa
tempo. Adaptar o orçamento não traria fonte, e é por isso que a mudança não foi
feita: o caminho que resolveu o caso foi o degrau da temporada, não o navegador do
proxy. Se algum host novo passar a resolver pelo FlareSolverr, a conta acima é o
ponto de partida.


## O `401` do `nixplay.lat` marcava link morto como verificado — resolvido

**Observado em 2026-10-29, com "Ponto Sem Retorno" (TMDB 1384216).** A Home
mostrava o selo **Verificado** e, ao abrir o player, a mensagem era *as fontes
conectaram, mas não enviaram dados*. A fonte gravada era
`nixplay.lat/movie/testelogado-vods/GwXanZ3Dj/1384216.mp4`, e uma leitura direta
com `Range` devolvia `HTTP 401` com o corpo `Credenciais inválidas.` (25 bytes).

**Diagnóstico.** Duas peças se somaram. O `401` não estava na lista de status que
condenam o link (`404`/`410`/`503`), então a sonda de cabeçalho o lia como "não
decidido" e aprovava — a postura tímida da sonda existia para não perder fonte
boa. E o passo zero do stream direto usava só essa sonda de existência: uma URL
que respondia qualquer coisa entrava na lista e **dispensava a cascata**, que é
quem teria achado o torrent do Torrentio.

**Correção.** O `401` entrou em `STATUS_DE_ARQUIVO_MORTO` (sem credencial não há
vídeo), e o passo zero passou a exigir `pareceVideoServido()`: um `Range` de 1 KB
cujo conteúdo precisa ter cara de mídia (`ftyp`, `#EXTM3U`, `Content-Type` de
vídeo). O mesmo vale para o catálogo do playerflix. Depois da correção, o mesmo
título foi re-testado: o link do `nixplay` foi descartado no log (`o VOD apontou
para uma fonte sem arquivo`) e a busca fechou com o torrent do Torrentio em
`pt-BR`.

**Efeito colateral encontrado no caminho.** A verificação da Home perguntava aos
provedores **sem o `imdb_id`** (a lista de tendências não o traz), e Torrentio e
addon Stremio só procuram por identificador. O mesmo título saía "sem fonte" na
rotina e com fonte no player. A rotina agora resolve os identificadores em lote
(`TmdbService::identificadoresEmLote()`, com cache) antes de testar cada página.

## O player abria outra obra no lugar do filme pedido — resolvido no porteiro

**Observado em 2026-10-30, com "Cara de Barro" (Clayface, TMDB 1400940).** O
usuário abriu o filme e o player tocou **outra obra**. A busca no APIBay
explicava: para o termo "Clayface" ele devolve, entre outros,
`The Batman S01E13 The Clayface of Tragedy 1080p` (episódio do desenho de 2004),
`Batman – One Bad Day - Clayface 1 (2023) (Comic) PDF` (quadrinho) e
`Joker's Asylum II - Clayface (2010)` (outro quadrinho).

**Diagnóstico.** O porteiro de relevância da montagem
([`nomeRelevante()`](../backend/app/Services/TorrentService.php:1165)) julgava
apenas palavras do título. "Clayface" está no nome dos três, então os três
passavam — e o primeiro com seeds ia para a lista. O player pedia o arquivo ao
media-service, que escolhe o maior vídeo do torrent: o desenho do Batman. O ano
não era conferido em lugar nenhum, então nem um release de 2010 era barrado.

**Correção.** O porteiro novo
([`fonteServeAoPedido()`](../backend/app/Services/TorrentService.php:1051)) julga
o que o nome prova: material de leitura (PDF/CBZ/EPUB/comic) nunca entra;
numeração de episódio não responde a pedido de filme; e ano declarado que não
bate com o do título (tolerância de um ano) é outra obra. A régua é conservadora
— nome sem ano, sem extensão e sem numeração passa —, e os casos de borda estão
em `PorteiroDaObraTest` (título "1917", resolução `1920x1080`, `.mkv.zip`,
"DOC" de documentário).

**O que ficou de fora.** O filme de 2026 só tem release TS/CAM em inglês, e a
política de idioma (`TORRENTS_SOMENTE_PT_BR_OU_LEGENDADO`) não oferece original
sem legenda PT-BR. Para esse título a busca devolve zero fontes — o que é
honesto, mas não é o mesmo problema deste registro.
