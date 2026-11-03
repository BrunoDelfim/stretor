# Frontend

Organização da SPA Vue 3 e o detalhamento das features de interface.

## Organização

O frontend separa responsabilidades em pastas próprias:

- **views/** — páginas, como [`HomeView.vue`](../frontend/src/views/HomeView.vue:1).
- **services/** — chamadas de API isoladas, como [`movies.js`](../frontend/src/services/movies.js:1).
- **stores/** — estado global com Pinia, como [`movies.js`](../frontend/src/stores/movies.js:1).
- **router/** — rotas em arquivo próprio.
- **components/** — toda a interface reutilizável.
- **constants/** — valores fixos de domínio, UI e API.
- **composables/** — lógica reativa reutilizável.

### Componentização rígida

As views não criam componentes complexos diretamente. Toda a interface
reutilizável vive em `components/`, e as views compõem esses componentes padrão
via props/slots, adaptando-os às particularidades de cada tela.

### Constantes

Nenhum número mágico fica solto nos componentes. Tempos de animação, limites de
exibição e o timeout das requisições vivem em `constants/`:

| Arquivo | Conteúdo |
|---------|----------|
| [`filmes.js`](../frontend/src/constants/filmes.js:1) | Gêneros, classificações, tamanhos de imagem e limites de exibição. |
| [`ui.js`](../frontend/src/constants/ui.js:1) | Tempos do carrossel, debounce da busca, scroll da navbar e sentinela. |
| [`api.js`](../frontend/src/constants/api.js:1) | Timeout das requisições e prefixo dos endpoints. |

O `TIMEOUT_REQUISICAO_MS` do [`api.js`](../frontend/src/constants/api.js:1) é de
**60 s**, não dos 20 s de uma requisição comum. A busca de fontes a frio percorre
três degraus — nativos, Torznab e YTS — e cada provedor paga o próprio tempo de
rede; medido no episódio que originou a investigação, o primeiro pedido levou
45 s antes de a rota Torznab ser corrigida e 14 s depois. Os 20 s originais
abortavam exatamente a busca que ainda ia responder, e o usuário via
"cancelado" no lugar de "nenhuma fonte".

### Composables

No Vue 3 os mixins foram descontinuados em favor dos **composables**: funções
que encapsulam lógica reativa e cuidam do próprio ciclo de vida, importadas
explicitamente por quem as usa.

| Composable | Responsabilidade |
|------------|------------------|
| [`useDebounce.js`](../frontend/src/composables/useDebounce.js:1) | Atrasa a emissão de um evento até o usuário parar de digitar. |
| [`useScrollSolidificacao.js`](../frontend/src/composables/useScrollSolidificacao.js:1) | Calcula a opacidade de fundo da navbar conforme a página rola. |

## Home unificada

A Home exibe filmes, animação e séries no mesmo grid, alimentada pelo endpoint
de tendências do dia (veja [API](api.md)). A store
[`movies.js`](../frontend/src/stores/movies.js:1) carrega as tendências por
padrão e a busca continua reaproveitando a mesma lista.

Cada item traz o campo `tipo` (`movie`/`tv`), que decide qual modal abre, e o
campo `verificado` (booleano), que alimenta o selo de verificação. O card
[`MovieCard.vue`](../frontend/src/components/MovieCard.vue:1) exibe título, ano,
classificação e um selo de tipo sobre a capa (verde-lima para filme, violeta para
série), sem alteração de layout. Na base da capa, o
[`SeloVerificacao.vue`](../frontend/src/components/SeloVerificacao.vue:1) mostra
**Verificado** (verde, com a data da prova no tooltip) quando o título tem fonte
provada e válida, e **Não verificado** (cinza) para prova vencida, veredito "sem
fonte" ou título que ainda não passou pelo agendador. O selo não intercepta o
clique (`pointer-events-none`), então não muda o comportamento do card.

O selo reflete a **mesma busca** que o botão Assistir dispara, e é por isso que a
verificação resolve o `imdb_id` da lista de tendências antes de perguntar aos
provedores (veja [Comandos](comandos.md#fontesverificar--a-carga-de-verdade)). Um
selo verde é a promessa de que existe uma fonte naquele momento — não apenas de que
alguém respondeu.

### O selo da série é por episódio

Para série, o selo do card responde pelo **primeiro episódio** da primeira
temporada — é a amostra mais barata de "esta série tem fonte". Isso não vale para
o modal: uma temporada pode ter o E01 no ar e o resto morto, e repetir o verde do
card em todas as linhas prometeria o que ninguém testou. Por isso a
[`ListaEpisodios.vue`](../frontend/src/components/ListaEpisodios.vue:1) exibe o
selo **de cada linha**, alimentado pelo `verificado` que o backend devolve por
episódio (veja [API](api.md#episódios-da-temporada)).

Quando a temporada é aberta, o modal chama
`POST /movies/{id}/temporada/{n}/verificar`, que **enfileira** o trabalho no
backend e responde na hora. A abertura só enfileira episódio **nunca verificado**:
prova vencida é assunto da varredura diária, e re-testar o acervo enquanto o
usuário olha a lista faria a tela parecer instável. Quem verifica é o worker
`queue`; o modal acompanha o `GET` da temporada a cada quatro segundos, e a barra
de progresso mostra `verificados de total · %` da temporada inteira.

Se o contador de `pendentes` não mexer por três leituras seguidas (12 s), o
modal desconfia de worker parado e chama `?sincrono=1` uma vez: o backend testa
uma fatia na hora e devolve os selos, em vez de deixar a tela congelada. O
backfill do acervo é do comando `fontes:episodios`
(veja [Comandos](comandos.md#fontesepisodios--o-selo-de-cada-episódio)).

## Modal de série

O clique em um item `tv` abre o
[`SerieModal.vue`](../frontend/src/components/SerieModal.vue:1), um irmão do
[`MovieModal.vue`](../frontend/src/components/MovieModal.vue:1) — não uma
variação dele. A decisão é deliberada: o fluxo de filme já funciona e não podia
ser arriscado. O layout visual é o mesmo (banner, informações, sinopse, elenco,
trailer e botões), mas abaixo dos botões entra o que só a série tem.

Ao abrir, a [`HomeView.vue`](../frontend/src/views/HomeView.vue:1) busca a ficha
completa (`detalhesSerie`) e o modal seleciona e carrega a **primeira temporada**
automaticamente. A troca de temporada recarrega a lista de episódios.

A temporada ativa é preservada ao fechar o player. O modal recebe
`:serie="filmeEmReproducao ? null : serieSelecionada"` — ou seja, o `serie` fica
`null` enquanto o player está aberto e volta ao objeto quando ele fecha.

O estado da temporada **não** mora no modal: ele é elevado à
[`HomeView.vue`](../frontend/src/views/HomeView.vue:1) (`temporadaAtivaSerie`) e
chega ao modal pela prop `temporada-ativa`, com as trocas voltando pelo evento
`atualizar-temporada`. A razão é o ciclo de vida: durante a reprodução o modal
sai de cena (`serie` vira `null`) e qualquer recriação do componente apagaria uma
seleção guardada internamente — foi o que fazia o usuário voltar à S01 ao fechar
o player. Com a fonte da verdade no pai, que nunca é remontado, o modal reabre
exatamente na temporada em que estava. O `watch` de `props.serie?.id` continua
guardando o último `id` **válido** para não confundir a ida e volta `null → id`
com uma troca de série.

- [`SeletorTemporada.vue`](../frontend/src/components/SeletorTemporada.vue:1) —
  balões clicáveis, um por temporada, com a ativa destacada. É o padrão dos
  streamings: todas as temporadas visíveis, troca com um clique. A faixa **quebra
  linha** em vez de rolar na horizontal: série longa (as oito temporadas de
  *Dexter*) escondia as últimas atrás de um scroll que ninguém percebia, e o modal
  parecia ter só as primeiras.

#### O número da temporada nem sempre é o que o público chama de temporada

O TMDB agrupa temporadas à sua maneira: em *Lupin*, a Parte 1 e a Parte 2 vivem
na temporada 1, a Parte 3 é a temporada 2 e a Parte 4 é a temporada 3. Um balão
escrito só "T3" faz o usuário concluir que a temporada nova não está ali. Por
isso o botão mostra o **nome** junto do número quando ele acrescenta algo
("T3 Parte 4"), e o `title`/`aria-label` trazem o texto completo — número, nome,
quantidade de episódios e ano. Quando o nome é o genérico do TMDB ("Temporada
3"), o balão fica só com o número.

O `temporadas` do [`SerieModal.vue`](../frontend/src/components/SerieModal.vue:1)
usa `numero_temporadas` como **piso**: se a lista detalhada vier curta (cache
antigo, payload do catálogo verificado que só traz o contador), a numeração é
completada até o total. Sem isso, o modal esconde temporada que existe.
- [`ListaEpisodios.vue`](../frontend/src/components/ListaEpisodios.vue:1) — cada
  episódio com capa, número, título, sinopse, nota e duração, além do skeleton de
  carregamento.

#### A arte da série cobre o episódio sem imagem

O TMDB nem sempre tem o `still` do episódio — séries antigas e episódios
recém-anunciados costumam vir sem. Antes, a linha caía na moldura cinza vazia.
Agora o [`SerieModal.vue`](../frontend/src/components/SerieModal.vue:1) calcula
`arteDaSerie` (a capa da série e, na falta dela, o backdrop) e a repassa à lista
pela prop `capa-serie`. O
[`ListaEpisodios.vue`](../frontend/src/components/ListaEpisodios.vue:1) resolve a
imagem com `imagemDoEpisodio()`: usa a capa do episódio quando existe e, senão,
repete a arte da série. A linha continua clicável e mantém a identidade visual em
vez de um retângulo vazio.

O botão de play do episódio emite a série com `temporada` e `episodio` anexados.
O [`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:1) repassa
esses campos na busca de fontes, e o backend monta o termo `Titulo S01E02`. O
título exibido durante o carregamento passa a incluir a numeração e o nome do
episódio.

## Rolagem infinita

O frontend observa o fim do grid com um `IntersectionObserver` (componente
[`InfiniteScrollSentinel.vue`](../frontend/src/components/InfiniteScrollSentinel.vue:1))
e, ao se aproximar do fim, busca a próxima página e a anexa à lista. Quando
`has_more` é `false`, a sentinela é desativada, nenhuma nova requisição é feita e
o fim da lista exibe a mensagem "Você chegou ao fim — não há mais filmes para
carregar no momento.". Durante uma busca ativa a rolagem infinita não é acionada.

O teto de páginas (`TMDB_MAX_PAGES`) é decidido no backend — veja
[API](api.md). O frontend apenas respeita o `has_more` que recebe.

## Player de reprodução

O botão "Assistir" abre o componente
[`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:1), um overlay
em tela cheia que conduz todo o fluxo de reprodução. Ele passa por quatro
estados visíveis:

1. **Procurando** — busca as fontes no backend na ordem da resposta: link direto
   do addon Stremio, scraper web (Pobreflix e agregadores) e, por último, os
   torrents.
2. **Tentando** — percorre as fontes em ordem ("Fonte 2 de 7"), já que
   dificilmente o filme terá fonte dublada logo na primeira tentativa.
3. **Preparando** — a fonte conectou e o vídeo está sendo convertido; a mensagem
   acompanha o momento (conectando, convertendo o áudio, convertendo o vídeo).
4. **Reproduzindo** — a playlist está pronta e o player é liberado.

O overlay **não anuncia a falha de cada fonte**. A queda de uma candidata é
silenciosa: o laço segue para a próxima e a tela continua em "procurando". Quando
a lista inteira falha, a busca é repetida em até `MAX_RODADAS_DE_BUSCA` rodadas
(com `ESPERA_ENTRE_RODADAS_MS` entre elas), sempre na mesma tela — o ganho está
nas falhas transitórias (CDN que pisca, conversão que cai na abertura), que antes
exigiam fechar e reabrir o episódio. Cada fonte ainda é insistida até
`TENTATIVAS_FONTE_REDE` vezes quando o motivo é `rede`, mas isso também acontece
sem texto de erro na tela.

A rodada extra só acontece se ela trouxer uma **lista diferente**. Uma repetição
idêntica — mesmos `id`s, na mesma ordem — não ganhou peer nem fonte nova em 1,5 s,
e insistir nela só refazia o caminho: era o caso do título com uma única fonte,
um torrent de um seed, em que as três rodadas varriam o backend para terminar no
mesmo "sem peers", com cara de laço infinito. A lista **vazia** continua fora
dessa regra, porque ali a repetição ainda tem valor: uma busca que falhou por
rede pode voltar cheia na rodada seguinte.

Só depois de esgotar as rodadas o overlay entra em **erro**, com a explicação do
que houve (`mensagemDeFalha`). O placar de motivos ganhou o rótulo `rede` (do
`motivo=rede` que o media-service devolve), com mensagem própria porque a
conclusão do usuário é outra: não é o lançamento que não tem fonte, é o caminho
até ela que falhou naquele momento.

O player é o **Plyr**, que recebe apenas uma fonte HLS válida
(`application/x-mpegURL`). Onde o navegador não toca HLS nativamente
(Chrome/Firefox), o `hls.js` faz a ponte; no Safari o suporte é nativo.

**Legendas.** Quando a fonte é do fallback legendado, ela traz o campo `legendas`
e o overlay anexa um `<track>` por idioma (PT-BR primeiro, inglês depois) ao
`<video>` **antes** de criar o Plyr — ele varre os `<track>` presentes na montagem
e forma o menu de legendas a partir deles. O `src` de cada faixa aponta para o
conversor do backend (`/api/v1/movies/legenda?url=...`), que devolve WebVTT: o
`<track>` do navegador não lê SRT. A primeira faixa (PT-BR quando há) já nasce
ligada. Num reposicionamento (seek) o player é remontado sobre o mesmo `<video>`;
as faixas são limpas e refeitas, para não duplicar. O ajuste mora em
[`montarFaixasDeLegenda()`](../frontend/src/components/PlayerOverlay.vue:347).

### Ordem de inicialização do player

A ordem importa e já causou vários bugs visíveis: o Plyr abria com altura mínima
e controles inertes, o overlay sumia antes do player aparecer, os segmentos
paravam de ser requisitados e — o mais grave — uma fonte já pronta era descartada
em sequência até esgotar a lista.

O fluxo correto, implementado em
[`iniciarPlayer()`](../frontend/src/components/PlayerOverlay.vue:348):

1. O container do vídeo usa **`v-if="estado === 'reproduzindo'"`** (não `v-show`),
   então o elemento só existe no DOM quando deve aparecer. Com `v-show`, o Plyr
   media um elemento com `display: none` e montava o wrapper com 0×0.
2. O estado é levado a `reproduzindo` **antes** do `nextTick`. Esse ponto já foi
   a causa de um loop: mantendo o estado em `preparando`, o container nem entrava
   no DOM, `elementoVideo` continuava `null` e `iniciarPlayer` devolvia `false` —
   o chamador entendia que a fonte falhou e apagava uma sessão que já estava
   pronta, repetindo isso para cada fonte da lista.
3. `await nextTick()` garante que o `<video>` já está renderizado e visível.
4. **O Plyr é criado primeiro**, e só depois o HLS é anexado — no evento `ready`,
   sobre `player.media`. Ao ser instanciado, o Plyr move o `<video>` para dentro
   do próprio wrapper; se o `hls.js` já estivesse anexado, essa movimentação
   quebrava a associação com o MediaSource, os segmentos deixavam de ser
   requisitados e o player tentava carregar a fonte por conta própria.
5. O `play()` **não** é chamado na criação do Plyr. O `autoplay` fica desligado
   de propósito: ligado, o Plyr tentava tocar no instante em que era montado —
   antes de o HLS existir — e a rejeição era descartada. Quem conduz a
   reprodução é o vigia descrito abaixo, que só age quando existe buffer.

O `hls.js` é criado com **`autoStartLoad: false`**, **`liveDurationInfinity:
false`** e **`backBufferLength: 90`**. Enquanto a conversão corre, a playlist é
`#EXT-X-PLAYLIST-TYPE:EVENT` e ainda não tem `#EXT-X-ENDLIST`; nesse cenário o
`hls.js` marca `details.live = true` — o `live` só vira `false` quando o
`#EXT-X-ENDLIST` aparece. Nesse modo ele deriva da playlist crescente uma
"borda" (a posição de sincronia, calculada a partir do último segmento já
publicado) e puxa o playhead para perto dela em três momentos: ao escolher o
trecho inicial (`getInitialLiveFragment()`), ao recomeçar a carga depois de um
erro de trecho (`resetStartWhenNotLoaded()`) e ao detectar que a reprodução se
afastou da borda (`synchronizeToLiveEdge()`). Como a playlist cresce junto com a
conversão, essa borda vive andando. O sintoma era o filme começar de um ponto
diferente a cada carregamento — o salto de `segmento-26` para `segmento-318`
(~20 min) — e a duração `Infinity`.

Configurar `startPosition` **não** resolve, porque o valor é ignorado no caminho
"ao vivo", e o `startLoad(0)` no evento `MANIFEST_PARSED` cobre apenas a partida:
ele define a posição inicial, mas qualquer recuo posterior devolve o playhead à
borda. A correção decisiva está em
[`fixarBordaAoPlayhead()`](../frontend/src/components/PlayerOverlay.vue:1146):
`liveSyncPosition` é um getter da classe `Hls` e não há configuração para
substituí-lo, então o componente define uma versão própria na instância,
devolvendo o `media.currentTime` atual. Com a borda presa ao playhead, os três
caminhos acima passam a apontar para onde o usuário já está — no começo o playhead
é zero e o filme abre do zero; durante a reprodução o ajuste vira inócuo; e
depois de uma busca a referência passa a ser o ponto buscado. O
`liveDurationInfinity: false` (padrão) evita que a duração vire `Infinity`, e o
`backBufferLength` alto preserva o que já foi assistido, permitindo voltar na
barra sem rebuscar tudo.

Esse mesmo arranjo é o que sustenta a **reprodução progressiva**: o media-service
libera a playlist assim que há 8 segmentos em disco, mesmo com o download em
andamento. O `hls.js` acompanha a playlist que cresce e pede cada novo segmento
conforme o playhead avança — enquanto um trecho toca, o próximo é baixado e
convertido, sem interrupção.

### Linha do tempo: a do filme, não a da playlist

Um reposicionamento no servidor reinicia a conversão no ponto pedido, e a playlist
nova começa em zero ali. Para o hls.js isso é o certo; para quem assiste, não —
o contador voltando a `00:00` no meio de um filme de duas horas é o tipo de coisa
que faz o player parecer quebrado.

O componente separa as duas réguas:

- **tempo de filme** é o que o usuário vê e o que a barra representa. A duração
  informada ao Plyr (`config.duration`) é sempre a total lida pelo ffprobe, mesmo
  depois de um reposicionamento.
- **tempo local** é a régua da playlist (0 = início do trecho convertido). É a
  língua de `media.currentTime`, `buffered`, `seekable`, `liveSyncPosition` e
  `alvoDeSeek`.

A ponte é [`instalarLinhaDoTempoAbsoluta()`](../frontend/src/components/PlayerOverlay.vue:1400),
que redefine o par `currentTime` do Plyr: a leitura soma `tempoBase` e a escrita
subtrai. Como mostradores, barra, percentual e atalhos passam todos por essas duas
propriedades, o player inteiro fala em tempo de filme — inclusive os atalhos de
teclado e o clique na barra — sem que o stream saiba de nada. Quem traduz na hora
da busca é
[`executarSeek()`](../frontend/src/components/PlayerOverlay.vue:1563): ele recebe
tempo de filme, converte para local para decidir entre mover o playhead, recarregar
um trecho já convertido ou pedir ao servidor que reconverta.

A decisão de como atender a busca é
[`executarSeek()`](../frontend/src/components/PlayerOverlay.vue:1610), sempre em
tempo local:

1. **já está em buffer** → move o playhead (instantâneo);
2. **até `MARGEM_CONVERSAO_S` (20 s) do fim do buffer contíguo** → `startLoad`: a
   conversão publica o resto em segundos, mais rápido que reconverter;
3. **qualquer outro ponto** → o servidor é chamado para reconverter a partir do
   tempo de filme escolhido. Vale para frente, para muito à frente e para antes do
   início do trecho atual.

A régua do que "já existe" é o **buffer contíguo** (`fimDoBufferContiguo()`), não o
`seekable`: numa playlist `EVENT` este último pode reportar `Infinity`, e aí toda
busca seria classificada como "já convertida" — o pedido ao servidor nunca
aconteceria, que era o sintoma de "só funciona dentro do convertido".

Dois detalhes que só aparecem com a barra absoluta:

- Voltar para **antes** do início do trecho atual não tem solução local (aqueles
  segmentos foram apagados no reposicionamento): a busca vira um novo pedido
  remoto, com o tempo de filme escolhido.
- O valor do `<input>` do Plyr é **percentual** (`min=0 max=100`), não segundos.
  Lê-lo como segundos mandava toda busca para os primeiros 100 s do título.
- Arrastar e soltar em pontos diferentes em sequência não perde o último clique:
  enquanto um reposicionamento corre, o alvo mais recente fica em
  `alvoRemotoPendente` e é atendido assim que o atual termina.

### Escolha do motor de HLS

A ordem dos testes importa. O código perguntava primeiro ao navegador se ele
tocava HLS nativo (`canPlayType('application/vnd.apple.mpegurl')`) e só depois
recorria ao `hls.js`. O problema é que o Chrome, o Edge e o Firefox respondem
`"maybe"` a esse tipo — não só o Safari. Como `"maybe"` é uma string verdadeira,
esses navegadores entravam pelo caminho do Safari: o `<video>` recebia a playlist
como `src` e ficava parado, porque nenhum deles decodifica HLS por conta própria.

Agora o `hls.js` tem prioridade sempre que
[`Hls.isSupported()`](../frontend/src/components/PlayerOverlay.vue:377) for
verdadeiro, e o caminho nativo fica como alternativa apenas para o Safari de
verdade. O vigia de reprodução também deixou de ser decidido por `canPlayType`:
ele é iniciado quando **não** existe instância do `hls.js`
([`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:663)), o que
cobre o caminho nativo sem depender de um teste que mente.

### Arranque da reprodução

O `play()` disparado no evento `MANIFEST_PARSED` era o ponto frágil: o manifesto
apenas foi interpretado, e ainda não há um byte do filme no MediaSource. Um
`play()` nesse instante esbarra num buffer vazio — o vídeo fica parado, o loading
some e o Plyr é liberado, mas o filme não começa.

O arranque agora espera o sinal certo: o evento **`FRAG_BUFFERED`**, que só
dispara com o primeiro trecho carregado **e anexado** ao buffer. É a partir daí
que o elemento tem o que tocar. O handler chama
[`vigiarReproducao()`](../frontend/src/components/PlayerOverlay.vue:1069), que
insiste em `play()` a cada 1 s (até 30 tentativas) enquanto o vídeo continuar
pausado. O vigia é idempotente — o `FRAG_BUFFERED` dispara a cada trecho e
reiniciar a contagem não faria sentido — e se encerra sozinho assim que o vídeo
toca, seja pelo vigia ou pelo clique do usuário.

#### O vigia só age no arranque

O vigia existe para vencer a política de autoplay, não para reimpor a
reprodução. Como o `FRAG_BUFFERED` dispara a cada trecho — e a conversão publica
um a cada poucos segundos —, a checagem de "está pausado" sozinha fazia o
`play()` voltar **toda vez que o usuário pausava**. A flag `usuarioPausou`,
alimentada pelos eventos `pause`/`play` do elemento, separa "ainda não começou"
de "o usuário pausou": o `FRAG_BUFFERED` só aciona o vigia quando ela for falsa,
e o próprio vigia sai de imediato quando ela for verdadeira.

O `pause` só conta como intenção do usuário quando **não** há busca em
andamento — durante uma busca o elemento pausa sozinho enquanto o alvo carrega,
e isso não é uma pausa. Pelo mesmo motivo o vigia também não tenta `play()`
enquanto `alvoDeSeek` estiver definido: um `play()` ali tocaria a partir do
buffer antigo, desfazendo a busca.

A recusa por autoplay é tratada em
[`tentarReproduzir()`](../frontend/src/components/PlayerOverlay.vue:1043): quando o
navegador devolve `NotAllowedError` (a interação do usuário se perde no meio das
requisições assíncronas), o player é silenciado e o `play()` é repetido — mutado
o autoplay é sempre permitido, o filme começa de verdade e o usuário só precisa
subir o volume.

Como o `MANIFEST_PARSED` é o último ponto em que se sabe que a playlist foi lida,
um alarme de 5 s confere se algum trecho chegou ao buffer; se a carga não andou
(uma playlist ao vivo descartada pelo `startLoad` deixaria a tela parada sem
nenhum erro visível), ele retoma com `startLoad(0)` e registra o aviso.

Quando a reprodução não anda, [`registrarErroDeMidia()`](../frontend/src/components/PlayerOverlay.vue:1020)
imprime no console o `MediaError` do elemento, o `readyState`, o estado de pausa
e a quantidade de faixas em buffer. Sem isso, `NotAllowedError` (autoplay
bloqueado), `NotSupportedError` (faixa que o MSE não decodifica) e um simples
buffer vazio produzem a mesma tela parada.

### Âncora do playhead no primeiro trecho

Prender a borda ao playhead resolve os recuos, mas havia um segundo caminho para
o filme abrir no meio: o `hls.js` pode escolher como trecho inicial um fragmento
bem à frente do começo. Para isso existe um ajuste de uma única vez no evento
`FRAG_LOADED` ([`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:499)):
quando o **primeiro** trecho carregado começa depois de ~0,5 s, o componente
volta o `media.currentTime` para zero; se o playhead já andou sozinho, ele também
é ancorado em zero. Uma flag (`primeiroTrechoAncorado`) garante que isso aconteça
só uma vez, para não interferir numa busca do usuário logo depois.

Esse ajuste **não** chama `startLoad()`. A primeira versão recarregava a partir
do zero nesse ponto, e o efeito era o inverso do pretendido: `startLoad` descarta
o buffer já anexado e reinicia o ciclo de carga, então o `FRAG_BUFFERED`
seguinte encontrava o buffer vazio outra vez e o `play()` nunca chegava a valer.
Com trechos de ~10 s, a carga reiniciava a cada trecho e o filme ficava
eternamente no primeiro quadro — a tela preta com a duração certa e o player
liberado. Como a borda "ao vivo" já está presa ao playhead, mover o cursor basta:
a carga seguinte parte de zero sozinha, sem descartar o que está em buffer.

Com o manifesto já parseado, o log `[player] manifesto:` informa `live`,
`startSN`, `endSN`, a quantidade de trechos e o `start` do primeiro — é o que
permite ver se o problema está na playlist (servidor) ou na escolha do trecho
(cliente).

### Teardown e concorrência

Fechar o player precisa encerrar **tudo** o que sobrou do filme anterior,
inclusive o torrent e o FFmpeg no servidor — senão a próxima reprodução encontra
o mesmo arquivo pela metade, herdando o estado da anterior. Do lado do
[`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:129),
`limparSessao()` faz, nesta ordem:

1. Marca `cancelado = true`.
2. Incrementa um **contador de geração** (`geracao`).
3. Cancela os timers de polling.
4. Guarda o id da sessão numa variável local, **zera `sessaoId` antes do
   `await`** e só então chama o servidor.

O contador é o que evita as corridas: as funções assíncronas do fluxo
(`tentarFontes`, `aguardarFonte`, `iniciarPlayer`) recebem a geração do momento
em que começaram e comparam com a atual em cada ponto de retomada. Se o usuário
fechou o player — ou recomeçou — no meio de uma requisição, a resposta que chega
depois é descartada em vez de ressuscitar a interface antiga.

A captura do `sessaoId` antes do `await` atende ao mesmo fim: sem ela, o passo de
encerrar usava o id que uma tentativa posterior já havia substituído, e o
servidor recebia um id que não era o da sessão a encerrar.
[`limparSessaoAtual()`](../frontend/src/components/PlayerOverlay.vue:1966) faz o
mesmo para o caso de uma fonte descartada no meio da fila.

Do lado do servidor, [`encerrarSessao`](../media-service/src/services/sessoes.js:2620)
marca a sessão como cancelada antes de qualquer espera, mata o FFmpeg e remove o
torrent do cliente compartilhado — ver
[Integrações](integracoes.md#ajustes-obrigatórios-no-media-service).

### Busca (seek)

A busca é decidida em
[`executarSeek()`](../frontend/src/components/PlayerOverlay.vue:1288) por três
caminhos, na ordem:

1. **Alvo já em buffer** — basta escrever `midia.currentTime`. Aqui **não** se
   chama `startLoad`: a versão anterior chamava em qualquer busca dentro do
   convertido, e `startLoad` descarta o buffer e reinicia o ciclo de carga — o
   `FRAG_LOADED` seguinte encontrava o playhead em zero e reancorava o filme no
   começo. Era a origem do "arrasto a barra e volto ao início".
2. **Fora do buffer, mas dentro do convertido** — o trecho existe no servidor, só
   não está carregado. Aí `startLoad(alvo)` é legítimo (não há buffer daquele
   ponto para preservar) e a borda presa ao alvo faz a carga seguir para o ponto
   buscado.
3. **Além do convertido** — o trecho ainda não existe: a conversão publica os
   segmentos na ordem do filme, então o pedido volta 404 e o `hls.js` emite um
   erro fatal depois de esgotar as próprias tentativas — embora a fonte esteja
   saudável. O handler de `ERROR` em
   [`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:484)
   reconhece esse caso (`NETWORK_ERROR` + `FRAG_LOAD_ERROR`) e **retoma a carga do
   ponto buscado** em intervalos de 2 s com `startLoad(media.currentTime)`, até o
   segmento aparecer. Cada trecho que chega (`FRAG_LOADED`) zera a contagem, e o
   limite de tentativas evita insistir num fluxo realmente quebrado.

Toda busca marca `usuarioBuscou`, que desliga a âncora do início pelo resto da
reprodução (ver "Âncora do playhead no primeiro trecho"). Sem essa marca, uma
busca feita antes de o primeiro trecho chegar seria desfeita pelo `FRAG_LOADED`
seguinte — a intenção do usuário sempre vence a âncora, em qualquer ordem de
eventos.

#### O Plyr não pode escrever no elemento

O Plyr tem o próprio handler de `seeking`, que escreve `media.currentTime` com o
valor da barra. Como o elemento clampeia esse valor ao fim do `seekable` — que,
numa playlist `EVENT`, cobre só o trecho convertido —, o Plyr acabava sendo o
autor do "arrasto a barra e volto ao início". Por isso
[`ligarControleDeSeek()`](../frontend/src/components/PlayerOverlay.vue:1183)
interrompe a propagação no `change` (`preventDefault` +
`stopImmediatePropagation`): quem escreve no elemento é só o `executarSeek()`.

#### O alvo fica guardado até o playhead chegar nele

`alvoDeSeek` não é liberado só porque o trecho que cobre o alvo chegou — só
quando `midia.currentTime` realmente alcançou o alvo. Enquanto ele estiver
definido, o handler de `seeked` reaplica o alvo se o `currentTime` tiver sido
reescrito para longe (o clamp do browser, por exemplo). Sem essa guarda, uma
reescrita logo depois da busca ficava sem quem a corrigisse.

O servidor também deixou de publicar segmentos pela metade: os `-hls_flags` de
[`iniciarConversao()`](../media-service/src/services/hls.js:804) ganharam
`temp_file`, que escreve `segmento-N.ts.tmp` e só renomeia ao fechar o arquivo.
Antes, o nome entrava na playlist antes de o arquivo terminar de ser escrito e um
pedido logo em seguida lia um trecho incompleto — o que abortava a carga e, na
janela inicial, devolvia o início à borda.

Para o trecho buscado descer mais rápido, o backend ainda precisa priorizar o
byte-range correspondente no WebTorrent; está no backlog do plano.

### Duração e barra de progresso

Enquanto a playlist é `EVENT`, o `hls.js` a enxerga como transmissão ao vivo: a
duração total fica `Infinity`, a barra não anda e o tempo decorrido sai errado.
A correção principal é no servidor: ao concluir a conversão, a playlist vira
`#EXT-X-PLAYLIST-TYPE:VOD` com `#EXT-X-ENDLIST`, e o Plyr passa a ler a duração
real sozinho.

Durante a conversão, porém, a playlist ainda é `EVENT` e o `hls.js` só conhece
os segmentos já publicados — a duração que ele calcula é a do trecho convertido,
não a do filme. O ffprobe já leu a duração total no media-service e ela chega
pelo status da sessão (`duracao`); o overlay a guarda em `duracaoTotal` e a
repassa ao Plyr em [`aplicarDuracaoReal()`](../frontend/src/components/PlayerOverlay.vue:999).

A via usada é a opção **`config.duration`** do Plyr, a duração "de fachada": o
getter interno de `duration` devolve esse número no lugar do `media.duration`
quando ele existe, então a barra representa o filme inteiro desde o primeiro
instante. É bem mais estável do que sobrescrever `duration` no `<video>` — uma
propriedade somente-leitura do `HTMLMediaElement`, que exige
`Object.defineProperty` e ainda depende de o Plyr reler o atributo. Como o Plyr
só redesenha os mostradores de tempo nos eventos `durationchange loadeddata
loadedmetadata`, disparamos um `durationchange` logo depois de trocar o valor. A
função é chamada em `MANIFEST_PARSED` e a cada `LEVEL_UPDATED`, para a barra não
encolher quando o `hls.js` recalcula a duração a partir dos `#EXTINF` já
publicados.

O CSS do componente força `.plyr` e `.plyr__video-wrapper` a ocuparem 100% da
altura do container com `aspect-video`; sem isso o wrapper não herda a área e o
vídeo colapsa. Falhas fatais do `hls.js` são capturadas e levam o overlay ao
estado de erro, em vez de deixar a tela preta sem aviso — exceto o trecho buscado
ainda não convertido, que é tratado com novas tentativas (ver "Busca (seek)").

### Buffer para redes lentas

Os padrões do `hls.js` (`maxBufferLength: 30`, `maxBufferSize: 60 MB`) assumem
banda confortável. Numa conexão abaixo de 1 Mbps o buffer enche e esvazia no
mesmo ritmo, e o player entra em `mediaError/bufferStalledError` a cada poucos
segundos — o vídeo trava, retoma, trava de novo. A instância em
[`PlayerOverlay.vue`](../frontend/src/components/PlayerOverlay.vue:377) sobe os
limites para dar folga a esse cenário:

- `maxBufferLength: 120` e `maxMaxBufferLength: 600` — o alvo de buffer vai a
  2 min e pode esticar até 10 min quando a rede permite;
- `maxBufferSize: 200 MB` — o teto de memória acompanha o buffer maior;
- `abrEwmaDefaultEstimate: 300 kbps` — a estimativa inicial de banda parte baixa,
  então o `hls.js` já começa escolhendo o nível mais leve em vez de tentar o
  topo e falhar;
- `maxBufferHole: 0.5` — tolera buracos maiores entre segmentos sem tratar como
  falha;
- `highBufferWatchdogPeriod: 1` e `nudgeMaxRetry: 10` — o vigia de buffer age mais
  rápido e insiste mais antes de desistir.

O custo é memória e latência de arranque maiores; em troca, a reprodução
sobrevive a oscilações de banda que antes a derrubavam.

### Mensagens de progresso

O overlay traduz o status cru do media-service em mensagens úteis via
[`mensagemDeProgresso()`](../frontend/src/components/PlayerOverlay.vue:1681).
Quando a fonte conectou mas não há peers, a mensagem ganha o sufixo "(sem
peers)"; quando há tráfego, mostra a contagem de peers e a velocidade. Isso
distingue "conectando" de "baixando de verdade" — antes, uma fonte morta exibia
"Aguardando dados da fonte..." indefinidamente sem que o usuário soubesse o
motivo.

Abaixo do contador "Fonte X de Y", o overlay mostra a **origem e o idioma** da
fonte em teste a partir de `provedor_rotulo` e do idioma deduzido pelo backend
(ex.: `Indexador (Torznab) · Dublado` ou `YTS · Idioma original`), em
[`tentarFontes()`](../frontend/src/components/PlayerOverlay.vue:1493). É o que
explica um áudio em inglês sem precisar caçar no log: se ali está `YTS`, a reserva
em inglês entrou em cena; se está `Indexador (Torznab)` com "Idioma original", foi
o indexador que não trouxe dublado. Ver
[Integrações](integracoes.md#de-onde-veio-a-fonte).

### Desistência de uma fonte

A fonte é considerada **vencedora assim que a playlist fica pronta no servidor**
(`status === 'pronto'` com `playlist` preenchido), em
[`aguardarFonte()`](../frontend/src/components/PlayerOverlay.vue:1781). Montar o
player é um passo separado: [`iniciarPlayer()`](../frontend/src/components/PlayerOverlay.vue:348)
não devolve mais booleano e não decide mais o destino da fonte.

O media-service também falha rápido quando a fonte não envia dados: se nenhum
byte chegar em 30 s, a sessão vai para `erro` e o overlay passa para a próxima
fonte sem esperar o timeout de 90 s.

Há ainda um caso que nem o timeout nem o `erro` cobriam: a fonte com **poucos
peers que conecta mas não entrega bytes**. Ela não gera erro — o torrent fica
vivo, só que a 0 MB/s — e prendia o usuário pelos 90 s inteiros. Para isso o
overlay acompanha a telemetria de `download` em
[`aguardarFonte()`](../frontend/src/components/PlayerOverlay.vue:1781): se nada
foi baixado **e** a velocidade segue zerada por `ESTAGNACAO_FONTE_MS` (20 s), a
fonte é abandonada e o laço segue para a próxima.

As duas condições são exigidas juntas de propósito. Só a velocidade não serve:
durante a análise do cabeçalho o WebTorrent pode passar alguns segundos sem
tráfego enquanto negocia com o peer, e uma fonte saudável seria descartada no
meio da leitura. Já ter baixado algo prova que a fonte está viva — e, a partir
daí, o `TIMEOUT_FONTE_MS` deixa de ser um relógio fixo: ele corre desde o último
byte baixado e se reinicia a cada avanço do download. É a mesma régua por
progresso que o media-service usa na espera por peças — enquanto a fonte entrega,
não importa o quão devagar ela seja; só a estagnação real (90 s sem byte novo) a
derruba.

Essa separação corrigiu um problema sério: antes, condicionar o sucesso ao
retorno de `iniciarPlayer` fazia uma falha de montagem do Plyr (evento `ready`
que não dispara, `player.media` nulo) descartar uma fonte perfeitamente válida —
o fluxo queimava a lista inteira de fontes por um problema de UI.

Cada fonte ocupa a fila por um teto de estagnação próprio (`TIMEOUT_FONTE_MS`,
90 s sem byte novo) em vez dos 5 minutos por relógio dos primeiros tempos: uma
fonte morta prende o usuário o mínimo possível e uma fonte lenta mas viva não é
cortada.

Ao descartar uma fonte por falha real (timeout ou `status === 'erro'`),
[`limparSessaoAtual()`](../frontend/src/components/PlayerOverlay.vue:1966) faz
duas limpezas:

1. **Destrói o `hls.js`** (`destruirPlayer()`). Sem isso, a instância antiga
   continuava viva tentando recarregar a playlist de uma sessão já apagada.
   Como o `hls.js` resolve caminhos relativos contra a base do documento,
   sobrava uma requisição nua `/media/sessao/<hash>` — sem `/playlist.m3u8` —
   que o Express não tem rota para atender (o `Cannot GET` no log do Nginx).
2. **Volta o estado para `preparando`**, desmontando o container do vídeo. O
   Plyr, ao ser destruído, deixa para trás um `<video>` desanexado; sem
   desmontar, a próxima fonte reutilizava um elemento inválido.

O erro fatal do `hls.js` é tratado à parte: ele apenas exibe a mensagem de falha
na UI, sem mexer no fluxo de fontes — que já terminou quando a playlist ficou
pronta.

A URL da playlist é validada em
[`urlPlaylist()`](../frontend/src/services/streaming.js:174) antes de chegar ao
player. Sem o prefixo público `/media`, o `hls.js` resolveria os caminhos
relativos contra a origem do frontend e o Nginx entregaria o `index.html` — o
navegador passava a baixar imagens em vez dos segmentos.

### Fonte que tocou até o fim

Quando o vídeo chega ao fim de verdade, o overlay avisa o backend e a fonte vira
histórico: na próxima abertura deste título ela volta na frente da fila, e o
usuário não paga de novo todo o tentativa-e-erro da busca.

Quem dispara o aviso é
[`vigiarFimDaReproducao()`](../frontend/src/components/PlayerOverlay.vue:1065),
montado no trecho comum aos dois motores de HLS (hls.js e o nativo do Safari) —
dentro do ramo do hls.js o relato nunca sairia no Safari. O gatilho é o playhead
cruzar `FIM_REPRODUZIDO` (95%) da **duração do filme**, e não o evento `ended`:
com a playlist `EVENT` o hls.js encerra o stream quando acaba o trecho já
convertido, e o `ended` dispara com o filme no meio. Como a timeline local começa
no ponto do último reposicionamento, a fração é medida sobre `tempoBase +
currentTime`.

O par fonte/título é congelado em `fonteEmReproducao` no início de cada tentativa
de [`tentarFontes()`](../frontend/src/components/PlayerOverlay.vue:1493) — ler
`props.filme` no momento do aviso misturaria episódios quando a troca acontece no
meio do filme. O aviso sai **uma vez por montagem** e é de fogo-e-esquece
([`reportarFonteReproduzida()`](../frontend/src/services/streaming.js:128)): falhar
em avisar não pode atrapalhar a reprodução em curso — o que se perde é o atalho da
próxima abertura, não esta.

### Sessão que sumiu do servidor

As sessões do media-service vivem num `Map` **em memória**. Se o processo cair e
o contêiner reiniciar (`restart: unless-stopped`), todas as sessões somem — e o
`GET /sessao/<id>/status` passa a responder `404 Sessão não encontrada`. Antes,
o frontend tratava esse 404 como falha transitória de rede e continuava
consultando para sempre: o overlay ficava preso em `preparando`, sem nunca
desistir da fonte nem passar para a próxima.

Agora [`statusSessao()`](../frontend/src/services/streaming.js:125) traduz o 404
num estado próprio, `inexistente`, e os dois laços de espera o tratam como
terminal:

- [`aguardarFonte()`](../frontend/src/components/PlayerOverlay.vue:1781) chama
  `limparSessaoAtual()` e devolve `'falhou'`, liberando a fila para a próxima
  fonte.
- [`aguardarReposicionamento()`](../frontend/src/components/PlayerOverlay.vue:1452)
  resolve com `null`, encerrando a espera do seek.

Qualquer outro erro HTTP continua sendo relançado, para não mascarar falhas
reais de rede.

### Conteúdo de fundo durante a reprodução

O player cobre a tela, mas nada abaixo dele é desmontado automaticamente. Sem
cuidado, a Home continua trabalhando por baixo e baixando imagens do TMDB — o
que competia com os segmentos do vídeo e aparecia como "imagens entre as
status".

Três medidas em [`HomeView.vue`](../frontend/src/views/HomeView.vue:92) mantêm o
fundo quieto enquanto o player está aberto:

1. O [`HeroCarousel`](../frontend/src/components/HeroCarousel.vue:5) recebe
   `:pausado` e limpa o `setInterval` do autoplay. Sem isso, ele trocava de slide
   a cada 7 s e baixava um backdrop novo a cada troca.
2. O [`MovieModal`](../frontend/src/components/MovieModal.vue:118) recebe `null`
   como filme, então o `backdrop_alta` (resolução original, a imagem mais pesada)
   sai do DOM. `filmeSelecionado` é preservado e o modal volta ao fechar.
3. O bloco do grid fica `invisible`, evitando que re-renders disparem novas
   capas.

Fechar o overlay encerra a sessão no media-service, liberando o torrent e o
processo de conversão. O polling do status usa os intervalos definidos em
[`ui.js`](../frontend/src/constants/ui.js:1).

## Skeletons de carregamento

Enquanto uma página está sendo buscada, o grid exibe cards fantasma no lugar dos
filmes reais, com um brilho que atravessa da esquerda para a direita (estilo
Netflix). O mesmo vale para o modal: os campos que dependem dos detalhes
(duração, gêneros, sinopse e elenco) aparecem como blocos animados até a resposta
chegar, enquanto título, capa, nota, ano e classificação — que já vêm da
listagem — permanecem visíveis desde o primeiro instante.

Os placeholders são compostos a partir de
[`SkeletonBlock.vue`](../frontend/src/components/SkeletonBlock.vue:1) e
[`MovieCardSkeleton.vue`](../frontend/src/components/MovieCardSkeleton.vue:1), e a
animação respeita `prefers-reduced-motion`.

## Próximos passos

- Endpoints consumidos: [API](api.md)
- Decisões por trás dessas features: [`plans/`](../plans/)
