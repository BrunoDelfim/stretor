<?php

/*
 * Listas separadas por vírgula vindas do ambiente. Vivem aqui, e não dentro do
 * serviço, porque as duas listas do Prowlarr (os indexadores e os que dependem
 * do proxy) partilham a mesma leitura: espaços aparados e entradas vazias fora.
 * O valor padrão entra quando a variável está ausente ou em branco.
 */
$lista = static function (?string $valor, array $padrao): array {
    $texto = trim((string) $valor);

    if ($texto === '') {
        return $padrao;
    }

    return array_values(array_filter(
        array_map('trim', explode(',', $texto)),
        static fn (string $item): bool => $item !== ''
    ));
};

return [
    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'media_service' => [
        'url' => env('MEDIA_SERVICE_URL', 'http://media-service:3000'),
    ],

    /*
     * Integração com o catálogo mundial de filmes (TMDB).
     * A chave fica exclusivamente no backend para não expor o token no browser.
     * O idioma e a região padrão priorizam conteúdo em PT-BR / Brasil.
     */
    'tmdb' => [
        'key' => env('TMDB_API_KEY'),
        'base_url' => env('TMDB_BASE_URL', 'https://api.themoviedb.org/3'),
        'image_url' => env('TMDB_IMAGE_URL', 'https://image.tmdb.org/t/p'),
        'language' => env('TMDB_LANGUAGE', 'pt-BR'),
        'region' => env('TMDB_REGION', 'BR'),
        'cache_ttl' => (int) env('TMDB_CACHE_TTL', 3600),
        // Teto de páginas da rolagem infinita. O TMDB reporta ~1000 páginas em
        // populares; carregar tudo desperdiça banda e sobrecarrega o DOM. Quem
        // procura algo específico usa a busca, que consulta o catálogo inteiro.
        'max_pages' => (int) env('TMDB_MAX_PAGES', 25),
    ],

    /*
     * Verificação de disponibilidade de fontes.
     *
     * É o que decide o que a Home e a busca podem mostrar. A regra é rígida: só
     * aparece título com fonte **provada**. Como provar isso exige bater nos
     * trackers, e bater demais derruba o acesso, a verificação é feita com
     * parcimônia:
     *
     *  - por página: cada página do /trending/all/day é uma unidade de trabalho;
     *  - sob comando: nada roda sozinho em desenvolvimento — só quando o
     *    operador chama `fontes:verificar`. No VPS, ligue VERIFICACAO_AGENDADA
     *    para o agendador cuidar da rotina diária no horário configurado;
     *  - em modo furtivo: uma requisição por vez, com pausa entre itens e entre
     *    páginas, para o rastro no tracker parecer tráfego humano.
     */
    'verificacao' => [
        'habilitada' => (bool) env('VERIFICACAO_HABILITADA', true),
        // A rodada diária é o que mantém a Home em dia. Fica ligada por padrão
        // porque o stack sobe com o container `scheduler` (`schedule:work`), que
        // é quem dispara o `fontes:verificar` no horário abaixo. Desligue só para
        // rodar a carga na mão durante um ajuste.
        'agendada' => (bool) env('VERIFICACAO_AGENDADA', true),
        'horario' => env('VERIFICACAO_HORARIO', '04:00'),
        // Sem configurar nada, verifica o mesmo número de páginas da rolagem.
        'paginas' => (int) env('VERIFICACAO_PAGINAS', env('TMDB_MAX_PAGES', 25)),
        'validade_horas' => (int) env('VERIFICACAO_VALIDADE_HORAS', 24),
        // Janela longa do veredito definitivo, em dias. Um "sem fonte" que
        // perguntou a todos os provedores não muda de um dia para o outro;
        // reexaminá-lo todo dia só gastaria o ritmo furtivo com o que o acervo já
        // respondeu. Quem pediu nova chance (busca inconclusiva) usa a validade
        // curta acima.
        'validade_dias_definitivo' => (int) env('VERIFICACAO_VALIDADE_DIAS_DEFINITIVO', 7),
        // Série e episódio usam janela curta: fonte de episódio cai do ar (pack
        // removido, token do CDN trocado) muito mais rápido que a de filme. Dois
        // dias é o ponto em que a prova ainda vale e o selo não mente.
        'validade_dias_serie' => (int) env('VERIFICACAO_VALIDADE_DIAS_SERIE', 2),
        // Orçamento por título. O stream direto de série percorre três páginas
        // (ficha, temporada e episódio); com o teto curto de antes a cascata era
        // cortada no meio e um título que só o acervo web tinha era gravado como
        // "sem fonte".
        'orcamento_titulo' => (int) env('VERIFICACAO_ORCAMENTO_TITULO', 45),
        // Episódios verificados por requisição do modal. Cada um custa uma busca
        // inteira nos provedores; dois cabem no tempo de uma resposta — medido em
        // 18 s por episódio no pior caso — e a fila continua na chamada seguinte.
        'episodios_por_requisicao' => (int) env('VERIFICACAO_EPISODIOS_POR_REQUISICAO', 2),
        // Teto de cada episódio na verificação sob demanda. É mais curto que o do
        // título porque aqui a resposta é síncrona e o navegador desiste em 60 s.
        'orcamento_episodio' => (int) env('VERIFICACAO_ORCAMENTO_EPISODIO', 20),
        // Quanto tempo a requisição do modal pode gastar antes de devolver o que
        // já tem. Os episódios que sobrarem voltam na chamada seguinte.
        'orcamento_requisicao' => (int) env('VERIFICACAO_ORCAMENTO_REQUISICAO', 40),
        // Horário e tamanho da varredura diária de episódios (`fontes:episodios`).
        // Fica antes da rodada principal para não disputar a rede com ela, e o
        // limite mantém a execução curta o bastante para caber numa madrugada.
        'horario_episodios' => env('VERIFICACAO_HORARIO_EPISODIOS', '02:30'),
        // 0 = sem teto: a varredura da madrugada percorre o acervo inteiro,
        // temporada a temporada, até não sobrar episódio sem prova. O que já foi
        // provado não volta (a fila é do que falta), então a rodada seguinte é
        // mais curta que a primeira.
        'episodios_limite_diario' => (int) env('VERIFICACAO_EPISODIOS_LIMITE', 0),
        'pausa_itens_ms' => (int) env('VERIFICACAO_PAUSA_ITENS_MS', 6000),
        'pausa_paginas_ms' => (int) env('VERIFICACAO_PAUSA_PAGINAS_MS', 45000),

        /*
         * Prova de bytes.
         *
         * O selo promete que o vídeo toca, e "tem seed" não promete isso: o pack
         * pode não ter o episódio, e o CDN pode devolver HTML com `200`. Ligada,
         * a verificação pede ao media-service que escolha o arquivo e leia os
         * primeiros bytes — a mesma etapa que o player faria. Nasce ligada porque
         * é isso que dá sentido ao selo; o `phpunit.xml` a desliga nos testes, onde
         * a sonda gastaria tráfego real.
         */
        'prova_bytes' => (bool) env('VERIFICACAO_PROVA_BYTES', true),
        // Prazo da prova por fonte. Um torrent de seed único precisa de mais
        // tempo que a sondagem de malha; a fonte direta responde em segundos.
        'prova_tempo' => (int) env('VERIFICACAO_PROVA_TEMPO', 20),
        // Quantos bytes do começo já provam que o arquivo abre. 256 KB cobrem o
        // `ftyp`/`moov` de um MP4 e o começo da playlist de um HLS.
        'prova_bytes_minimos' => (int) env('VERIFICACAO_PROVA_BYTES_MINIMOS', 262144),
        // Fontes testadas por verificação. A lista já vem ordenada pela melhor
        // fonte; duas cobrem o caso de a primeira ter morrido sem encarecer a
        // rodada inteira.
        'prova_max_fontes' => (int) env('VERIFICACAO_PROVA_MAX_FONTES', 2),
    ],

    /*
     * Busca de fontes para reprodução, organizada em três degraus.
     *
     * O primeiro degrau é a busca nativa do backend: HTTP direto nos trackers
     * públicos PT-BR, mais os acervos amplos (APIBay, Knaben, Torrentio, addons
     * Stremio hospedados e BT4G). É aqui que o sistema faz por conta própria o
     * trabalho; nenhum serviço externo precisa estar de pé para achar um release
     * dublado.
     *
     * O segundo degrau é o indexador Torznab (Prowlarr), e o terceiro é o YTS.
     * A cascata só desce um degrau quando o anterior não devolveu fonte dublada
     * válida — detalhes da política em [`CatalogoProvedores`].
     *
     * Toda credencial aqui é opcional: faltando uma chave, o provedor é pulado e
     * a busca segue. Nenhuma configuração ausente derruba o fluxo.
     */
    'torrents' => [
        // --- Degrau 1: busca nativa no backend ---

        /*
         * Trackers públicos PT-BR lidos direto por HTTP. Nasce vazia porque os
         * dois domínios que a ocupavam morreram — veja docs/integracoes.md. Um
         * endereço morto só paga erro a cada termo; preencha para reativar.
         */
        'trackers_br_urls' => env(
            'TORRENTS_TRACKERS_BR_URLS',
            ''
        ),
        // Caminho da página de busca dentro desses trackers.
        'trackers_br_busca' => env('TORRENTS_TRACKERS_BR_BUSCA', 'index.php'),

        // APIBay é a API pública do Pirate Bay: JSON limpo, sem chave, e com o
        // campo `imdb` — que serve para descartar homônimos na hora.
        'apibay_url' => env('TORRENTS_APIBAY_URL', 'https://apibay.org'),

        // Torrentio resolve streams a partir do imdb_id, então é o único
        // provedor nativo que consegue buscar por identificador e não por nome.
        'torrentio_url' => env('TORRENTS_TORRENTIO_URL', 'https://torrentio.strem.fun'),

        /*
         * Idiomas pedidos ao Torrentio, separados por vírgula. O Torrentio
         * aceita essa configuração embutida na URL e, sem ela, responde com o
         * catálogo padrão — quase todo em inglês. Com "portuguese" ele passa a
         * incluir os provedores que publicam releases nacionais (Comando, BluDV,
         * ThePirateBay com faixa PT), que é de onde saem os lançamentos
         * "Dublado"/"Dual Áudio". Vazio desliga o filtro e volta ao padrão.
         */
        'torrentio_idiomas' => env('TORRENTS_TORRENTIO_IDIOMAS', 'portuguese'),

        /*
         * Consulta ampla do Torrentio para séries: além da busca filtrada por
         * idioma, repete a mesma rota **sem** o segmento `language=`. O filtro é
         * um corte na origem e esconde packs que não declaram o idioma do jeito
         * que ele reconhece ("multi áudio" mal grafado, "legendado"); sem o
         * filtro, o parser interno classifica pelo nome do release. Filme não
         * entra nessa segunda consulta. Desligue para voltar à consulta única.
         */
        'torrentio_busca_ampla' => (bool) env('TORRENTS_TORRENTIO_BUSCA_AMPLA', true),

        // BT4G varre a rede DHT inteira: costuma achar o release PT-BR que os
        // trackers indexados não têm. A lista de espelhos é separada por
        // vírgula; o domínio principal sai do ar com frequência.
        'bt4g_urls' => env('TORRENTS_BT4G_URLS', 'https://bt4gprx.com'),

        /*
         * Knaben — meta-buscador dos indexadores públicos, por HTTP JSON.
         *
         * Cobre trackers que os provedores nativos não varrem e é de onde saem
         * os packs nacionais das séries antigas (nos testes, o release "S01
         * Completa Legendado PT-BR"). A chave liga/desliga existe porque ele
         * bate num único host externo; se ele cair ou passar a limitar
         * requisições, dá para desligá-lo sem tocar no código.
         *
         * Atenção ao contrato: ele só busca de verdade com `search_type=100%`
         * (ver [`ProvedorKnaben`]).
         */
        'knaben_habilitado' => (bool) env('TORRENTS_KNABEN_HABILITADO', true),
        'knaben_url' => env('TORRENTS_KNABEN_URL', 'https://api.knaben.org/v1'),
        // Quantos resultados pedir por termo. Curto de propósito: cada termo é
        // uma requisição, e o corte de idioma da cascata descarta o resto.
        'knaben_limite' => (int) env('TORRENTS_KNABEN_LIMITE', 20),

        /*
         * Addons Stremio hospedados, separados por vírgula. O provedor genérico
         * consulta cada endereço pelo protocolo `/stream/{type}/{id}.json` e
         * reaproveita a leitura do Torrentio. Cada entrada pode trazer o caminho
         * de configuração junto do host (ex.: `.../language=portuguese`).
         *
         * O Torrentio tem provedor próprio e não precisa estar aqui; a lista é
         * para os demais — hoje, o TPB+.
         */
        'stremio_addons' => $lista(
            env('TORRENTS_STREMIO_ADDONS'),
            ['https://thepiratebay-plus.strem.fun']
        ),

        /*
         * Teto de páginas de detalhe abertas em paralelo por busca. Cada detalhe
         * é uma requisição no tracker, então um termo genérico ("Homem-Aranha")
         * pode devolver dezenas de candidatos — sem teto, a resposta da API
         * estoura o tempo do usuário.
         */
        'max_detalhes_busca' => (int) env('TORRENTS_MAX_DETALHES_BUSCA', 16),

        // Tempo limite, em segundos, de cada requisição HTTP a um provedor.
        'tempo_limite' => (int) env('TORRENTS_TEMPO_LIMITE', 15),

        /*
         * Teto próprio dos provedores de acervo mundial (BT4G e APIBay).
         *
         * Eles varrem a rede DHT inteira e são os mais lentos da cascata: nos
         * testes, o BT4G gastou 30 s (dois espelhos) para devolver zero fontes
         * PT-BR, e o APIBay 19 fontes em 351 ms. Como a rodada de abertura é
         * sequencial, um BT4G lento consumia o orçamento inteiro e os provedores
         * por identificador (Torrentio, addons Stremio) ficavam `nao_consultado`
         * — o inverso do problema que a rodada de abertura veio resolver.
         *
         * O teto curto não os descarta: eles continuam sendo perguntados, só não
         * podem segurar a rodada sozinhos. O Knaben, que é quem traz os packs
         * nacionais, mantém o teto cheio (`tempo_limite`).
         */
        'acervo_mundial_tempo_limite' => (int) env('TORRENTS_ACERVO_MUNDIAL_TEMPO_LIMITE', 8),

        /*
         * Socorro pelo FlareSolverr na busca nativa (degrau 1).
         *
         * O FlareSolverr sempre esteve no stack, mas só servia ao Prowlarr: os
         * provedores nativos falavam HTTP direto e batiam de frente no
         * Cloudflare. Foi assim que o BT4G passou a responder 403 e os trackers
         * PT-BR sumiram. Com isto ligado, o [`ClienteHttp`] tenta a requisição
         * direta e, quando ela vem bloqueada (403/429/503 ou a página "Just a
         * moment..."), reenvia pelo FlareSolverr — que abre um navegador e
         * resolve o desafio. É o mesmo caminho que o Stremio usa por baixo.
         *
         * Desligado, os provedores voltam ao HTTP direto de antes. Sem
         * `FLARESOLVERR_URL` configurada, o socorro simplesmente não acontece e
         * nada quebra.
         */
        'proxy_nativo' => (bool) env('TORRENTS_PROXY_NATIVO', true),

        /*
         * Teto, em segundos, da chamada ao FlareSolverr. Ele abre um Chromium e
         * resolve o desafio, o que leva bem mais que uma requisição comum; o
         * valor fica acima do `maxTimeout` que enviamos a ele, para que o erro
         * venha dele (com diagnóstico) e não de um corte nosso.
         */
        'proxy_nativo_timeout' => (int) env('TORRENTS_PROXY_NATIVO_TIMEOUT', 70),

        // Vários trackers respondem 403 para cliente sem User-Agent de navegador.
        'user_agent' => env(
            'TORRENTS_USER_AGENT',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36'
        ),

        /*
         * Orçamento de tempo, em segundos, para a busca inteira — os três degraus
         * somados.
         *
         * Cada degrau já tinha o seu próprio teto, mas os tetos não conversavam:
         * um provedor bloqueado custa o `tempo_limite` da tentativa direta mais o
         * `proxy_nativo_timeout` do socorro pelo FlareSolverr, e isso se repete a
         * cada termo do episódio. Como a cascata é sequencial, o pior caso é a
         * soma de tudo — e essa soma não tinha limite nenhum. O resultado era o
         * `/fontes` passar dos 60 s que o frontend espera
         * (`TIMEOUT_REQUISICAO_MS`) e a requisição ser cancelada antes de a lista
         * chegar à tela.
         *
         * Este é o único relógio que a busca inteira enxerga: o
         * [`CatalogoProvedores`] o abre no início e o fecha na saída, e o
         * [`ClienteHttp`] o consulta para não iniciar um socorro de 70 s a poucos
         * segundos do fim. Ao estourar, a cascata para onde está e devolve o que
         * já recolheu — uma lista parcial é melhor do que nenhuma.
         */
        'orcamento_busca' => (int) env('TORRENTS_ORCAMENTO_BUSCA', 45),

        /*
         * Orçamento de tempo, em segundos, só para o canal do stream direto.
         *
         * Ele é separado do da cascata porque o custo é de outra ordem. Um provedor
         * de torrent responde em milissegundos; o stream direto paga uma
         * renderização de navegador (FlareSolverr) por página, de 10 a 15 s cada, e
         * precisa de duas páginas no mínimo — a listagem da série e a do episódio.
         * Com um prazo único, a cascata de torrents consumia o orçamento inteiro e
         * o stream direto, que roda como primeiro método da mesma busca, nascia sem
         * tempo: o FlareSolverr respondia 200 com a página do episódio quando
         * chamado à mão, mas o provedor desistia antes de chamá-lo, porque
         * `restante()` já devolvia zero.
         *
         * Quando a cascata entra — o stream direto voltou vazio —, este orçamento
         * **soma** ao dela; quem impede a soma de estourar o tempo do frontend é o
         * `tempo_total_busca`: cada canal é aberto com o menor prazo entre o seu e
         * o teto global.
         *
         * O padrão é **30 s**, e não os 45 de antes. Medido no acervo real: um
         * título que o scraper não tem gastava até 41 s varrendo termos, agregador
         * e motor (com renderização do FlareSolverr pelo caminho) e deixava a
         * cascata com o que sobrava dos 55 s — quando ela recolhia 26 fontes, boa
         * parte do trabalho era jogada fora por falta de tempo para a segunda fase
         * e para a peneira de malha. Trinta segundos ainda cobrem as duas
         * renderizações de uma série (listagem + episódio) e devolvem metade do
         * teto global para quem responde em milissegundos.
         */
        'stream_direto_orcamento' => (int) env('TORRENTS_STREAM_DIRETO_ORCAMENTO', 30),

        /*
         * Teto, em segundos, da busca inteira — os dois métodos de indexação
         * somados, quando os dois chegam a rodar.
         *
         * O stream direto roda primeiro e, quando acha, a cascata de torrents é
         * dispensada; mas quando ele volta vazio os dois orçamentos somariam e o
         * pior caso passaria dos ~60 s que o frontend espera
         * (`TIMEOUT_REQUISICAO_MS`). Este é o freio que vale para a busca toda:
         * nenhum canal é aberto com prazo além dele, então o método que roda
         * depois só enxerga o tempo que sobrou. O primeiro pode gastar o seu
         * orçamento à vontade; a soma dos dois nunca passa daqui.
         *
         * O padrão (55) fica logo abaixo do limite do frontend, com folga para o
         * transporte e a montagem da resposta. Zero ou negativo cai no mínimo de
         * 1 s imposto pelo [`OrcamentoBusca`].
         */
        'tempo_total_busca' => (int) env('TORRENTS_TEMPO_TOTAL_BUSCA', 55),

        // --- Degrau 2: indexador Torznab (Prowlarr) ---

        /*
         * Sem chave, o degrau é simplesmente pulado e a busca desce para o YTS.
         * A `torznab_url` aponta para a raiz do indexador.
         */
        'torznab_url' => env('TORRENTS_TORZNAB_URL', ''),
        'torznab_key' => env('TORRENTS_TORZNAB_KEY', ''),
        // Categoria Torznab de filmes (2000 = Movies).
        'torznab_categoria' => env('TORRENTS_TORZNAB_CATEGORIA', '2000'),
        /*
         * Categoria Torznab de séries (5000 = TV). É uma chave separada porque
         * o Prowlarr filtra por categoria: pedir um episódio com `cat=2000`
         * (filmes) devolve zero resultados, por mais que o release exista. Era
         * por isso que uma série só vinha vazia mesmo com o indexador saudável.
         */
        'torznab_categoria_serie' => env('TORRENTS_TORZNAB_CATEGORIA_SERIE', '5000'),

        /*
         * Orçamento de tempo, em segundos, para o degrau inteiro em uma busca.
         *
         * O custo deste degrau é um produto de três fatores que crescem sem
         * combinar entre si: os termos do episódio, as duas consultas por termo e
         * os indexadores cadastrados no Prowlarr. A varredura é sequencial, e
         * cada indexador pode gastar quatro tentativas só para descobrir a rota
         * certa — os que ficam atrás do CloudFlare ainda respondem pelo
         * FlareSolverr, com vários segundos por consulta. Enquanto havia um
         * indexador isso cabia; com o ThePirateBay e o TorrentGalaxy na lista, o
         * `/fontes` de um episódio passou dos 60 s que o frontend espera
         * (`TIMEOUT_REQUISICAO_MS`) e a requisição era cancelada antes de a lista
         * chegar à tela. Ao estourar o orçamento, o degrau para e devolve o que
         * já recolheu: perder um indexador é melhor do que perder a busca.
         */
        'torznab_orcamento' => (int) env('TORRENTS_TORZNAB_ORCAMENTO', 8),

        // --- Degrau 3: YTS (reserva em inglês) ---

        // O domínio principal do YTS (yts.mx) é bloqueado por DNS em vários
        // provedores de hospedagem. O espelho yts.gg responde com o mesmo
        // contrato da API v2, então é ele que fica como padrão.
        'base_url' => env('TORRENTS_BASE_URL', 'https://yts.gg'),
        'cache_ttl' => (int) env('TORRENTS_CACHE_TTL', 1800),

        /*
         * Prazo do cache de resultado **vazio**, bem menor que o prazo normal.
         *
         * O cache de vazio existe para não martelar um site que não tem o título —
         * mas ele não pode trancar a porta por meia hora quando o vazio foi culpa
         * do caminho. O fallback de stream direto gasta um orçamento curto em
         * raspagens encadeadas: um blip de rede, uma página que não responde ou o
         * prazo consumido por uma consulta lenta devolvem "nenhuma fonte" sem que
         * isso diga qualquer coisa sobre o acervo. Com o prazo curto, a próxima
         * tentativa volta a ter chance sozinha.
         */
        'cache_ttl_vazio' => (int) env('TORRENTS_CACHE_TTL_VAZIO', 120),

        /*
         * --- Fallback: stream direto (MP4/HLS) ---
         *
         * O último recurso para conteúdo antigo ou raro em PT-BR, onde os
         * torrents já morreram. Quando a cascata inteira termina sem nenhuma
         * fonte aproveitável, o [`ProvedorStreamDireto`] **raspa a web** atrás de
         * um link de vídeo tocável (MP4 ou HLS) e devolve uma fonte com
         * `tipo=direto` — o player a reproduz pelo media-service, que faz o
         * proxy/remux, sem WebTorrent.
         *
         * A descoberta é autônoma: o provedor monta a query, consulta um motor de
         * busca leve e extrai o vídeo do HTML das páginas. Não há mais dependência
         * de uma API externa estática.
         *
         * É opt-in: desligado, o comportamento é exatamente o de antes e nenhuma
         * requisição extra acontece.
         */
        'stream_direto_habilitado' => (bool) env('TORRENTS_STREAM_DIRETO_HABILITADO', false),

        /*
         * Motores de busca usados para resolver o termo em páginas candidatas,
         * separados por vírgula. Com mais de um endereço, o provedor tenta o
         * próximo quando o primeiro falha ou devolve zero resultados — a busca
         * degrada, não quebra.
         *
         * O padrão é o **SearXNG interno** do compose
         * (`http://searxng:8080/search`), e não uma instância pública nem um
         * buscador comercial. O SearXNG que sobe junto com o stack tem cota
         * própria, devolve JSON limpo (`format=json`) e não depende de terceiros.
         * O DuckDuckGo foi removido do projeto: além de bloquear o IP dos
         * containers com status 202, exigia parsing de HTML e detecção de captcha
         * que só existiam para contornar o bloqueio. Se um dia for preciso
         * redundância, ela deve vir de outra instância SearXNG — nunca de um
         * buscador comercial.
         *
         * O tipo de cada motor é inferido do endereço (`searx` → SearXNG,
         * `brave` → Brave) ou forçado com o prefixo `tipo:url`. O host interno
         * `searxng` contém `searx`, então é inferido como SearXNG sem precisar de
         * prefixo. O endereço é só o endpoint de busca — a query (`q`) e o
         * `format=json` são acrescentados na hora da requisição.
         */
        'stream_direto_motores' => $lista(
            env('TORRENTS_STREAM_DIRETO_MOTORES'),
            [
                'http://searxng:8080/search',
            ]
        ),

        /*
         * Chave da API oficial do Brave Search. Sem ela, um motor do tipo `brave`
         * é descartado da lista antes de qualquer requisição — a API responde 401
         * e o endereço só gastaria uma volta do laço.
         */
        'stream_direto_brave_key' => env('TORRENTS_STREAM_DIRETO_BRAVE_KEY', ''),

        /*
         * Termos de intenção de streaming, separados por vírgula. São colados ao
         * título (e à numeração do episódio) para formar a query. "assistir
         * online dublado" é o que os sites brasileiros usam no `<title>`;
         * "legendado" entra como reserva. Vazio usa o padrão embutido.
         *
         * A query é **natural**: não há mais operador `site:` amarrando a busca a
         * um domínio fixo. Quem decide se o resultado serve é a prova de mídia na
         * extração, não o domínio — assim, derrubar um provedor não derruba a
         * busca.
         */
        'stream_direto_termos' => $lista(env('TORRENTS_STREAM_DIRETO_TERMOS'), []),

        /*
         * Teto de termos consultados por busca. Cada termo é uma requisição ao
         * motor de busca, e buscadores bloqueiam quem dispara em rajada: um
         * episódio gera dezenas de termos (4 grafias de numeração × 5 intenções,
         * mais as variações sem intenção e o título original), e consultar todos
         * de uma vez é o caminho mais curto para o rate limit. O corte mantém os
         * termos mais precisos — que são os primeiros da lista — e descarta a
         * cauda.
         *
         * O teto caiu de 8 para 5: com a lista de domínios de vídeo enxugada e a
         * validação estrita do vídeo, os termos da cauda quase nunca acrescentam
         * candidato novo — só gastam orçamento. Os cinco primeiros já cobrem as
         * grafias de numeração e as intenções principais.
         */
        'stream_direto_max_termos' => (int) env('TORRENTS_STREAM_DIRETO_MAX_TERMOS', 5),

        /*
         * Intervalo, em milissegundos, entre duas consultas ao motor de busca. O
         * atraso é sorteado entre o mínimo e o máximo a cada consulta, para que a
         * cadência não seja um relógio fixo — que também é padrão de bot. Zero
         * desliga a espera (útil em teste).
         *
         * O intervalo caiu (de 800–2200 para 400–1200): o teto de termos menor já
         * reduz o número de consultas, e a espera entre elas pode ser mais curta
         * sem virar rajada. O sorteio continua, para a cadência não ser fixa.
         */
        'stream_direto_intervalo_min' => (int) env('TORRENTS_STREAM_DIRETO_INTERVALO_MIN', 400),
        'stream_direto_intervalo_max' => (int) env('TORRENTS_STREAM_DIRETO_INTERVALO_MAX', 1200),

        /*
         * Teto de páginas abertas por busca. Cada página é uma requisição, e o
         * fallback é socorro, não catálogo: uma vez que há links tocáveis, gastar
         * o orçamento em mais páginas só atrasa a resposta.
         *
         * O teto voltou de 10 para 6. O valor alto fazia sentido quando a lista
         * de domínios de vídeo estava inflada com clones mortos: era preciso
         * abrir muitas páginas para, por sorte, alcançar o agregador certo. Com a
         * lista enxuta (só quem tem player nativo) e a validação estrita do
         * vídeo, as primeiras páginas já são as boas — e o teto menor evita que a
         * busca gaste 40 s abrindo lixo quando não há nada a achar.
         */
        'stream_direto_max_paginas' => (int) env('TORRENTS_STREAM_DIRETO_MAX_PAGINAS', 6),

        /*
         * Teto de fontes que o direto entrega. É diferente do teto de páginas: o
         * que encerra a varredura é a **primeira página que rende**, não uma
         * contagem, então este número só corta o excesso de espelhos que uma
         * mesma página pode trazer. Sem ele, um agregador que devolve cinco
         * mirrors do mesmo episódio encheria a lista com o que o usuário não
         * distingue.
         *
         * Zero ou negativo desliga o corte: aí a lista vai inteira.
         */
        'stream_direto_max_fontes' => (int) env('TORRENTS_STREAM_DIRETO_MAX_FONTES', 2),

        /*
         * Passe do Cloudflare para os hosts com **desafio embutido**.
         *
         * O `superflixapi.quest` fecha a página do episódio com um widget
         * Turnstile que publica de volta na própria URL. Nenhum servidor vence
         * esse widget: o FlareSolverr não o reconhece (registra
         * `Challenge not detected!`) e o clique é humano. O passe é o que o
         * navegador do usuário ganha ao vencer o desafio — o cookie
         * `cf_clearance` e/ou o token `cfv` que a página liberada passa a
         * carregar na query —, e vale para este backend porque os dois saem pelo
         * **mesmo IP**. O host anuncia o prazo na própria resposta
         * (`x-cloudflare-captcha-ttl-minutes: 45`).
         *
         * Sem passe, a página do episódio é a tela de verificação: o provedor
         * descarta a candidata registrando o motivo, sem gastar o socorro do
         * FlareSolverr numa porta que ele não abre. Vencido o prazo, volta a ser
         * tela de verificação — basta colar um passe novo.
         */
        'passe_cloudflare_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TORRENTS_PASSE_CLOUDFLARE_HOSTS', 'superflixapi.quest'))
        ))),
        'passe_cloudflare_clearance' => env('TORRENTS_PASSE_CLOUDFLARE_CLEARANCE', ''),
        'passe_cloudflare_token' => env('TORRENTS_PASSE_CLOUDFLARE_TOKEN', ''),
        'passe_cloudflare_agente' => env('TORRENTS_PASSE_CLOUDFLARE_AGENTE', ''),

        /*
         * Teto, em segundos, de cada requisição do fallback (motor de busca ou
         * página de streaming). Curto de propósito: o fallback roda depois do
         * orçamento principal e não pode empurrar a resposta além dos 60 s que o
         * frontend espera.
         *
         * O teto caiu de 10 para 8. Com a lista de domínios enxuta e o descarte
         * de site morto antes da extração, a página que não responde rápido
         * dificilmente é a boa — e 8 s ainda cobrem a renderização do FlareSolverr
         * nos sites que montam o player por JavaScript.
         */
        'stream_direto_tempo_limite' => (int) env('TORRENTS_STREAM_DIRETO_TEMPO_LIMITE', 8),

        /*
         * Barreira de conteúdo impróprio do scraper de stream direto.
         *
         * O buscador web é uma caixa preta: para um título conhecido, ele pode
         * devolver, no meio dos agregadores de vídeo, um link de site adulto que
         * apenas compartilha uma palavra do nome. Foi o que aconteceu com "Donas
         * de Casa Desesperadas", cujo resultado incluiu o domínio
         * `xvideos-cdn.com`. Com esta chave ligada, o [`MotorBuscaWeb`] descarta
         * a URL na origem e o [`ProvedorStreamDireto`] revalida a página e cada
         * link de vídeo antes de virar fonte — a lista negra vive em
         * [`FiltroConteudoAdulto`].
         *
         * Desligar só faz sentido para depurar a própria barreira: sem ela, o
         * scraper volta a abrir qualquer página que o motor devolver.
         */
        'stream_direto_filtro_adulto' => (bool) env('TORRENTS_STREAM_DIRETO_FILTRO_ADULTO', true),

        /*
         * Relevância da página pelo título, no scraper de stream direto.
         *
         * A prova de mídia responde "aqui tem player?", mas não "o vídeo é o
         * pedido?". Uma página de fandom *sobre* a série embute o trailer e passa
         * na prova de mídia; um agregador devolve um episódio qualquer de outro
         * programa quando o título pedido não está no acervo. Foi assim que
         * "American Horror Story" abriu um episódio aleatório vindo do
         * `dramatotal.fandom.com` e um `historia-4` do Tokyvideo.
         *
         * Com esta chave, a página só é aceita se o endereço ou o `<title>`
         * trouxerem ao menos este número de palavras-chave distintas do título
         * (sem as palavras de ligação e sem a numeração do episódio). O padrão é
         * 2: um título composto ("American Horror Story") precisa de duas
         * palavras ("american" + "story") para provar relevância — uma só
         * ("american") casaria com `americanas.com.br` e `americansportshop.com.br`,
         * que apareceram no log. Zero desliga a checagem e volta ao critério
         * antigo, só a prova de mídia.
         */
        'stream_direto_min_palavras_chave' => (int) env('TORRENTS_STREAM_DIRETO_MIN_PALAVRAS_CHAVE', 2),

        /*
         * Busca direta nos agregadores, antes do motor de busca web.
         *
         * O motor aberto (SearXNG) é a peça frágil do stream direto: quando os
         * motores grandes suspendem o IP do container, sobra o Bing, que devolve
         * só plataforma legal — e a lista negra descarta tudo, deixando a busca
         * vazia **antes** de abrir qualquer página. Esta chave liga o atalho que
         * contorna o problema: em vez de perguntar ao motor onde o episódio mora,
         * o provedor pergunta direto à busca interna dos agregadores de vídeo
         * ([`BuscaAgregadores`]), cujo resultado já é a página do título.
         *
         * É complementar, não substituto: as páginas que voltam daqui passam
         * pelo mesmo crivo (relevância, prova de mídia, extração) das que vêm do
         * motor, e o motor continua rodando em seguida se a busca direta não der
         * em nada. Desligar restaura o fluxo antigo, só pelo motor web.
         */
        'stream_direto_busca_direta' => (bool) env('TORRENTS_STREAM_DIRETO_BUSCA_DIRETA', true),

        /*
         * Travessia de players de embed, depois da extração do HTML.
         *
         * Há página em que o player não está na página: o agregador embute um
         * iframe de um serviço de terceiro (o `plenoflu.com`, no caso do
         * `verpobreflix.net`) e é lá dentro que o vídeo mora. A extração comum só
         * enxerga o iframe — que serve de prova de mídia e nada mais —, então a
         * página era descartada como "sem arquivo de vídeo" com o episódio a uma
         * chamada de distância. Com esta chave ligada, o [`ResolvedorEmbed`]
         * percorre a cadeia conhecida até o master.m3u8 assinado.
         *
         * Só cadeias abertas entram: os provedores atrás de Cloudflare Turnstile
         * ou de cifra dentro do navegador continuam fora de alcance, com o motivo
         * documentado em `docs/integracoes.md`. Desligar restaura o
         * comportamento anterior, de aceitar apenas o que a página entrega pronta
         * em texto claro.
         */
        'stream_direto_resolver_embeds' => (bool) env('TORRENTS_STREAM_DIRETO_RESOLVER_EMBEDS', true),

        /*
         * Fonte endereçável pelo id do TMDB (passo zero do stream direto).
         *
         * O fallback procura a página do título por busca; há provedor, porém,
         * que aceita o **id do TMDB** direto e devolve o arquivo de vídeo, sem
         * página intermediária e sem embed. Como o id já está em mãos — é a
         * chave da rota `/fontes/{id}` —, essa é a fonte mais barata de todas: o
         * provedor resolvido por meio dela encerra a busca antes de o motor
         * sequer ser consultado. Desligar restaura o fluxo antigo, que só
         * descobre página por busca.
         */
        'stream_direto_resolver_vod' => (bool) env('TORRENTS_STREAM_DIRETO_RESOLVER_VOD', true),

        /*
         * Sondagem de existência do arquivo: antes de aceitar o que o espelho
         * entregou, o cliente HEAD a URL e confirma que o CDN está servindo
         * algo. Sem isto, um link morto (404) faz a busca dispensar a cascata
         * e o FFmpeg só reclama dentro da conversão, com o agregador seguinte
         * jamais perguntado.
         *
         * Desligada, o fluxo é exatamente o antigo: só o espelho entra.
         */
        'stream_direto_sondar_url' => (bool) env('TORRENTS_STREAM_DIRETO_SONDAR_URL', true),

        /*
         * Espelhos do provedor endereçável por id, em ordem de tentativa.
         *
         * Os domínios giram com frequência e nem sempre carregam o mesmo
         * acervo, então a lista é o que evita depender de qual espelho está
         * saudável na hora da busca: o primeiro que resolver encerra. Vazia, cai
         * no padrão embutido no código (`vizer.autos`).
         */
        'stream_direto_vod_hosts' => $lista(env('TORRENTS_STREAM_DIRETO_VOD_HOSTS'), []),

        /*
         * Fonte direta pelo `fshd.link` (terceira fonte do passo zero). O host é
         * configurável porque o domínio gira com frequência.
         */
        'stream_direto_resolver_fshd' => (bool) env('TORRENTS_STREAM_DIRETO_RESOLVER_FSHD', true),
        'stream_direto_fshd_host' => env('TORRENTS_STREAM_DIRETO_FSHD_HOST', 'https://fshd.link'),

        /*
         * Catálogo de embeds endereçável pelo id do TMDB (segunda fonte do
         * passo zero).
         *
         * O VOD devolve o arquivo pronto; este devolve os players do título, já
         * etiquetados por idioma, e a receita do player transforma o embed em
         * arquivo. Vale porque dispensa a busca: o id do TMDB é a chave, e a
         * descoberta é o elo que mais falha no conteúdo raro. Desligar restaura
         * o passo zero do jeito que era, só com o VOD.
         */
        'stream_direto_resolver_playerflix' => (bool) env('TORRENTS_STREAM_DIRETO_RESOLVER_PLAYERFLIX', true),

        /*
         * Endereço do catálogo. Os domínios desta família giram; deixar vazio
         * usa o padrão embutido no código (`playerflix.ink`). Um host escrito
         * sem esquema recebe `https://`.
         */
        'stream_direto_playerflix_host' => env('TORRENTS_STREAM_DIRETO_PLAYERFLIX_HOST', ''),

        /*
         * Addons Stremio na frente, mas só o que eles entregam como **arquivo
         * pronto** (`url`).
         *
         * O link direto não depende de malha e é a resposta mais barata que
         * existe; por isso ele ganha a primeira chance. O que o addon devolve
         * como torrent não passa por aqui — torrent é o último degrau da busca,
         * e forçá-lo na frente estava trocando o Pobreflix e os agregadores web
         * por um magnet. O resultado da consulta fica em cache, então a cascata
         * relê o mesmo addon sem pagar outra requisição.
         */
        'addons_diretos_primeiro' => (bool) env('TORRENTS_ADDONS_DIRETOS_PRIMEIRO', true),

        /*
         * Bypass do cache de consultas aos provedores. Com isto ligado, a busca
         * ignora a **leitura** do cache e reconsulta o provedor; o resultado novo
         * é gravado por cima, então as chamadas seguintes já veem o valor fresco.
         * Serve para tirar da frente um resultado limitado que ficou preso no
         * cache antes de uma correção, sem esperar o TTL nem limpar o Redis.
         */
        'cache_bypass' => (bool) env('TORRENTS_CACHE_BYPASS', false),

        /*
         * Com isto ligado, a montagem final entrega só a pilha boa — dublado e
         * dual áudio provados — quando ela sozinha já alcança o mínimo. Se o
         * PT-BR não chega lá, a reserva completa a lista, para o player ter
         * alternativa. Os packs de idioma não provado não contam para o mínimo:
         * entram pela reserva, no fim da lista. Desligue quando o suporte a
         * legendado/original passar a ser o padrão.
         */
        'apenas_pt_br' => (bool) env('TORRENTS_APENAS_PT_BR', true),

        /*
         * Corte duro de idioma: só áudio PT-BR provado na lista final.
         *
         * O `apenas_pt_br` acima decide *quanto* da reserva entra para completar
         * o mínimo — mas a reserva ainda carrega original e legendado, o que
         * enche a lista de releases que o usuário brasileiro não aproveita. Com
         * esta chave ligada, a montagem final descarta de vez tudo que não seja
         * áudio PT-BR provado: sobram dublado e dual áudio. O original em inglês
         * e o legendado (áudio original com legenda PT-BR) somem, mesmo que a
         * lista fique menor que o mínimo.
         *
         * É um corte mais duro que o `apenas_pt_br`: aquele é sobre *quanto* de
         * reserva entra, este é sobre *se* a reserva entra. Desligue quando
         * quiser a lista completa de volta, com a reserva no fim.
         */
        'somente_pt_br_ou_legendado' => (bool) env('TORRENTS_SOMENTE_PT_BR_OU_LEGENDADO', true),

        /*
         * Relevância de título na montagem final.
         *
         * Os provedores por nome (APIBay, Knaben, BT4G) não filtram por título:
         * devolvem o que a busca deles achar. Quando o termo de busca perde o
         * título — o caso do original não-latino, em que "兰香如故 S01E01" vira só
         * "S01E01" —, eles devolvem uma página de releases de séries aleatórias,
         * que entravam na lista como se fossem o título pedido. Com esta chave, um
         * release só vira fonte se o nome trouxer ao menos este número de
         * palavras-chave do título buscado (traduzido **ou** original). O padrão é
         * 2, a mesma régua do stream direto; zero desliga o porteiro e volta ao
         * critério antigo, só seeds e magnet.
         */
        'montagem_min_palavras_chave' => (int) env('TORRENTS_MONTAGEM_MIN_PALAVRAS_CHAVE', 2),

        /*
         * Fallback legendado: quando NENHUM provedor entregou áudio PT-BR, a
         * busca deixa de devolver lista vazia e passa a oferecer as fontes de
         * idioma original — diretas e reserva dos torrents — com legendas
         * anexadas. O player toca o áudio original e o usuário lê a legenda.
         *
         * A regra de idioma da legenda é "PT-BR e inglês quando existirem, só
         * inglês quando não houver PT-BR". Sem nenhuma legenda utilizável, o
         * fallback não se aplica e o aviso "ainda não disponível em português"
         * continua. Desligue a chave para voltar ao comportamento estrito de
         * só servir áudio PT-BR.
         */
        'legendas_fallback' => (bool) env('TORRENTS_LEGENDAS_FALLBACK', true),

        /*
         * Acervo de legenda endereçável por identificador (o mesmo IMDB usado na
         * busca). A resposta traz, em `default_subs`, as faixas disponíveis para
         * o título/episódio; o [`BuscaLegendas`] escolhe PT-BR e inglês.
         */
        'legendas_host' => env('TORRENTS_LEGENDAS_HOST', 'https://data.vidsrc.sh'),

        /** Prazo de cada tentativa de requisição de legenda, em segundos. */
        'legendas_tempo_limite' => (int) env('TORRENTS_LEGENDAS_TEMPO_LIMITE', 5),

        /** Tentativas da consulta ao acervo — ele oscila entre `200` e `504`. */
        'legendas_tentativas' => (int) env('TORRENTS_LEGENDAS_TENTATIVAS', 3),

        /** Validade do cache da lista e do arquivo de legenda já convertido. */
        'legendas_cache_ttl' => (int) env('TORRENTS_LEGENDAS_CACHE_TTL', 21600),

        /*
         * Hosts cujas legendas o conversor aceita baixar. É a barreira contra
         * SSRF no endpoint de conversão: sem ela, um `url` arbitrário viraria um
         * proxy aberto para a rede interna. Podem ser estendidos por quem trocar
         * de provedor de legenda.
         */
        'legendas_hosts_permitidos' => [
            'vidapi.cloud',
            'vidsrc.sh',
            'vidsrc.to',
            'vidsrc.xyz',
            'vidsrc.me',
            'cloudorchestranova.com',
        ],

        /*
         * Busca de packs de temporada no fim da cascata de episódio.
         *
         * Um episódio isolado de série antiga raramente tem seeds; o pack da
         * temporada segue vivo porque é o que a comunidade ainda procura. Com
         * isto ligado, quando nenhum termo de episódio achou fonte dublada, a
         * busca tenta "S01 completa" / "Temporada 1 completa". O media-service
         * baixa só o arquivo do episódio pedido de dentro do pack.
         *
         * Fica atrás de configuração para poder desligar sem reverter código.
         */
        'packs_habilitados' => (bool) env('TORRENTS_PACKS_HABILITADOS', true),

        /*
         * Exceção de idioma só para pack de temporada.
         *
         * O corte de `apenas_pt_br` existe porque o player não aproveita áudio em
         * outro idioma — mas o pack é o último recurso de uma série antiga, e a
         * esmagadora maioria deles não vem marcada como dublado. Sem a exceção, o
         * pack é encontrado e descartado, e a lista volta vazia (foi o caso de
         * American Horror Story). Com isto ligado, só a fonte **marcada como
         * pack** sobrevive ao corte sem ser dublada; episódios e filmes continuam
         * sujeitos ao corte normal. O pack não é áudio PT-BR provado: ele não
         * conta para o mínimo e vai para a reserva, depois dos episódios de
         * qualquer idioma. É o que mantém o pack do Torrentio atrás dos episódios
         * do Knaben, do TPB+ e do APIBay.
         */
        'packs_qualquer_idioma' => (bool) env('TORRENTS_PACKS_QUALQUER_IDIOMA', true),

        /*
         * Termos de série no fim da cascata de episódio.
         *
         * Os buscadores por nome casam todas as palavras do termo, e os termos
         * que já existem carregam ruído que zera o recall justamente nos packs
         * nacionais das séries antigas: "S01E01" e "completa" não aparecem no
         * nome de "1ª 2ª 3ª Temporadas Dublado e Legendado". Com isto ligado, a
         * busca acrescenta termos sem numeração e sem "completa" ("... dublado",
         * "... temporada 1") depois de tudo o mais; as fontes que vêm deles são
         * julgadas pelo gate de temporada do CatalogoProvedores, que descarta o
         * que não declarar a temporada pedida.
         */
        'termos_serie_habilitados' => (bool) env('TORRENTS_TERMOS_SERIE_HABILITADO', true),

        /*
         * Piso de fontes boas que dispensa a reserva.
         *
         * A cascata junta o que acha em PT-BR provado (dublado e dual áudio) e o
         * resto vira reserva. Quando o PT-BR sozinho alcança este piso, a lista
         * final é só ele. Quando não alcança, a reserva completa até o teto de
         * fontes — é o caso de um filme que só tem release em inglês, em que a
         * alternativa evita uma lista de um item só. O piso **não** é o tamanho
         * máximo da lista: quem limita é o teto de vinte.
         */
        'minimo_fontes' => (int) env('TORRENTS_MINIMO_FONTES', 15),

        /*
         * Meta de fontes PT-BR que a coleta tenta alcançar antes de parar.
         *
         * Antes, a cascata parava no primeiro termo que trouxesse uma dublada e
         * completava o resto com original — o que enchia a lista de releases
         * errados. Agora ela segue termo a termo até juntar esta meta ou esgotar
         * os degraus; o que passar disso é reserva.
         *
         * Com `buscar_todos` ligado (o padrão), esta meta deixa de encerrar a
         * busca: ela só marca o ponto em que não vale mais insistir nos termos
         * restantes do degrau atual. Quem encerra é o orçamento.
         */
        'meta_pt_br_coleta' => (int) env('TORRENTS_META_PT_BR', 6),

        /*
         * Segunda tentativa pelo título original.
         *
         * A busca pergunta primeiro pelo título traduzido — é o que os trackers
         * brasileiros publicam. Quando essa primeira fase não junta PT-BR
         * suficiente, vale repetir a busca pelo título original: algumas
         * traduções ficam curtas demais para o buscador do site ("Homem-Aranha"
         * devolve o desenho, "Spider-Man" devolve o filme). Desligada, a busca
         * fica só com o título traduzido e economiza orçamento — ao custo de
         * perder o release que só aparece pelo nome internacional.
         */
        'titulo_original_segunda_tentativa' => (bool) env('TORRENTS_TITULO_ORIGINAL_SEGUNDA_TENTATIVA', true),

        /*
         * Buscar em todos os provedores, sem encerrar na primeira meta atingida.
         *
         * Ligada (padrão), a cascata percorre o registro inteiro: cada provedor
         * recebe os termos até render `fontes_suficientes_por_provedor` fontes
         * PT-BR e então é deixado de lado — não por ter falhado, mas por já ter
         * dado o que tinha —, e a busca segue para o próximo. Um provedor sem
         * fonte ou indisponível é pulado na hora. O efeito é uma lista montada
         * com o que **cada** provedor oferece, em vez de parar no primeiro que
         * bate a meta.
         *
         * O preço é latência: como a busca não encerra cedo, o orçamento global
         * (`orcamento_busca`) passa a ser o único freio. Desligue só se precisar
         * do comportamento antigo, de resposta rápida com o primeiro acerto.
         */
        'buscar_todos' => (bool) env('TORRENTS_BUSCAR_TODOS', true),

        /*
         * Cobertura completa: descer todos os degraus mesmo com a meta batida.
         *
         * Desligada (padrão), a cascata encerra assim que junta `meta_pt_br_coleta`
         * fontes dubladas — rápida, mas os degraus de baixo nunca são consultados e
         * o relatório de cobertura os mostra como `nao_consultado`. Ligada, a meta
         * só encerra a repetição de termos do degrau atual e a cascata desce até o
         * último, uma consulta por degrau, para que "perguntamos a todos?" tenha
         * resposta verificável no relatório. O preço é a latência do indexador;
         * ligue quando precisar de certeza, não no fluxo comum.
         */
        'cobertura_completa' => (bool) env('TORRENTS_COBERTURA_COMPLETA', false),

        /*
         * Fontes aproveitadas de um provedor a partir das quais ele deixa de ser
         * consultado nos termos seguintes.
         *
         * Cada termo da cascata é uma nova rodada de requisições contra todos os
         * degraus; numa série nova os termos passam de vinte e a soma estoura o
         * tempo que o frontend espera. Este teto por provedor corta a repetição:
         * quem já entregou este tanto de fontes que passaram pelo gate não é
         * perguntado de novo. Não afeta a ordem final da lista e não vale para os
         * provedores por identificador, que são consultados uma única vez. Em `0`
         * o corte é desligado.
         */
        'fontes_suficientes_por_provedor' => (int) env('TORRENTS_FONTES_SUFICIENTES_POR_PROVEDOR', 4),

        /*
         * Teto de packs inspecionados por busca.
         *
         * O nome do pack quase sempre prova o idioma; só quando ele não prova é
         * que o backend abre o conteúdo pelo media-service — caro e lento. Este
         * teto limita quantos packs podem pagar esse preço em uma mesma busca.
         */
        'inspecao_packs_limite' => (int) env('TORRENTS_INSPECAO_PACKS_LIMITE', 6),

        /*
         * Tempo limite, em segundos, da inspeção de um pack no media-service.
         *
         * A leitura dos metadados depende de achar peers para o magnet; sem
         * teto, um pack morto seguraria a busca inteira. Ao estourar, o backend
         * desiste e joga o pack na reserva.
         */
        'inspecao_timeout' => (int) env('TORRENTS_INSPECAO_TIMEOUT', 12),

        /*
         * Tempo de cache do veredito da inspeção, em segundos (padrão 24h).
         *
         * Só respostas definitivas entram no cache: o resultado de uma inspeção
         * que estourou o tempo não vira "não é dublado" permanente.
         */
        'inspecao_cache_ttl' => (int) env('TORRENTS_INSPECAO_CACHE_TTL', 86400),

        /*
         * Teste de malha: a peneira final contra fontes mortas.
         *
         * O `seeds` do provedor é estático e envelhece — um release com "12
         * seeds" pode estar morto há meses. Com esta chave ligada, antes de a
         * lista sair cada torrent é sondado no media-service (`/api/media/
         * verificar`), que abre o magnet e mede a malha de verdade; a fonte sem
         * peer é descartada. É o que impede o caso "Super Psychic Policeman
         * Chojo": o release existe (com legenda), mas tem 0–1 peers e nunca
         * conecta — o player ficava tentando e não tocava nada.
         *
         * A sondagem é **fail-open**: se o media-service estiver fora do ar, se a
         * requisição estourar o prazo ou voltar malformada, a fonte é mantida —
         * não há prova de que esteja morta. Só o veredito definitivo reprova.
         * Desligue a chave para servir a lista como veio da busca.
         */
        'liveness_fontes' => (bool) env('TORRENTS_LIVENESS_FONTES', true),

        /*
         * Quantos magnetes podem ser sondados por busca. A lista já chega
         * reduzida ao teto de fontes, então o valor cobre o caso normal; serve
         * de trava para o teste não crescer junto com a cascata.
         */
        'liveness_max_fontes' => (int) env('TORRENTS_LIVENESS_MAX_FONTES', 4),

        /*
         * Teto de tempo, em segundos, do teste de malha no media-service. Cada
         * magnet paga o custo da sua própria medição; sem teto, um magnet mudo
         * seguraria a busca inteira. O teste termina antes quando a fonte prova
         * vida cedo, então este prazosó é pago por uma fonte que nunca provou.
         */
        'liveness_tempo_limite' => (int) env('TORRENTS_LIVENESS_TEMPO_LIMITE', 9),

        /*
         * Tempo, em milissegundos, que o media-service observa a malha de uma
         * fonte antes de reprová-la. Fica abaixo do tempo limite acima para que o
         * media-service responda primeiro — o mesmo desenho da inspeção de pack.
         */
        'liveness_espera_ms' => (int) env('TORRENTS_LIVENESS_ESPERA_MS', 6000),

        /*
         * Fontes comprovadas: o histórico do que já tocou até o fim.
         *
         * A malha diz se a fonte *deve* conectar; o histórico diz que ela
         * **serviu o título inteiro**, nas mãos do usuário. Com a chave ligada, a
         * busca devolve essas fontes na frente da fila e o player as tenta antes
         * das que acabaram de ser descobertas — o mesmo trabalho de tentativa e
         * erro não é pago duas vezes no mesmo título. Elas passam pelo teste de
         * malha como qualquer outra, então uma comprovada que morreu desde então
         * não bloqueia nada: o resto da lista segue atrás dela.
         */
        'fontes_salvas' => (bool) env('TORRENTS_FONTES_SALVAS', true),

        /*
         * Quantas fontes comprovadas são lembradas por título (e, ao mesmo tempo,
         * quantas a busca devolve). O teto existe para o histórico não competir
         * com o achado de agora: três candidatas já cobrem a variação normal de
         * um mesmo release entre trackers, e o que passa disso só gastaria a
         * sondagem de malha em fonte velha.
         */
        'fontes_salvas_max' => (int) env('TORRENTS_FONTES_SALVAS_MAX', 3),

    ],

    // --- Provisionamento do Prowlarr (degrau 2) ---

    /*
     * O Prowlarr sobe junto com o stack, mas nasce sem chave conhecida pelo
     * backend e sem indexador cadastrado. O comando `prowlarr:provisionar`,
     * chamado pelo entrypoint do backend, lê a chave da API no config.xml do
     * volume compartilhado e cadastra os indexadores PT-BR abaixo.
     *
     * `config_path` vazio desativa o provisionamento: nesse caso o backend
     * espera que TORRENTS_TORZNAB_KEY venha do ambiente (Prowlarr externo).
     */
    'prowlarr' => [
        'url' => env('PROWLARR_URL', env('TORRENTS_TORZNAB_URL', 'http://prowlarr:9696')),
        'config_path' => env('PROWLARR_CONFIG_PATH', ''),
        'tempo_limite' => (int) env('PROWLARR_TEMPO_LIMITE', 20),

        // Nome exibido no Prowlarr caso o schema não traga um.
        'rotulo_padrao' => env('PROWLARR_ROTULO_PADRAO', 'Índice público PT-BR'),

        /*
         * Ids das definições Cardigann que viram indexador, separados por
         * vírgula. O id é o `definitionFile` como o Prowlarr o expõe, sem a
         * extensão `.yml`; a lista sai do ambiente para poder mudar sem tocar no
         * código.
         *
         *   - `1337x`: definição oficial, embutida no Prowlarr. Tracker público
         *     estável, acervo amplo e um dos que devolvem release marcado como
         *     dublado. Vive atrás do CloudFlare, então depende do proxy abaixo.
         *   - `thepiratebay`: cena PT-BR com "Dublado"/"Dual Áudio" e acesso
         *     livre; não passa pelo CloudFlare, logo fica no caminho direto.
         *   - `torrentgalaxy`: mesmo tipo de acervo dublado e de acesso livre,
         *     porém atrás do CloudFlare — por isso entra também no proxy.
         *
         * A lista é curta de propósito: indexador morto não melhora a busca, só
         * gasta uma consulta por termo — e a cascata pergunta quatro termos por
         * episódio. Um id a mais só entra quando provar que traz fonte PT-BR.
         *
         * `torrentdosfilmes` saiu daqui depois que o domínio foi sequestrado. A
         * definição continua versionada em docker/prowlarr/Definitions/Custom
         * para o dia em que o site voltar, mas **fora do provisionamento**: não
         * faz sentido pagar uma consulta por termo num endereço que hoje serve
         * site de apostas, nem ressuscitar no painel o que já foi removido à
         * mão. Para reativar, basta devolvê-la a esta lista.
         */
        'indexadores' => $lista(
            env('PROWLARR_INDEXADORES'),
            ['1337x', 'thepiratebay', 'torrentgalaxy']
        ),

        /*
         * Subconjunto de `indexadores` que o CloudFlare barra, separado por
         * vírgula. O Prowlarr recusa o cadastro enquanto o teste de busca falha,
         * e é justamente com "blocked by CloudFlare Protection" que o 1337x e o
         * TorrentGalaxy respondem. O FlareSolverr sobe junto com o stack, o
         * backend o cadastra como proxy e associa estes indexadores por tag —
         * depois disso o teste passa e o indexador nasce ativo.
         *
         * Os que não estão aqui (hoje, o ThePirateBay) são testados direto.
         * `proxy_ativo` em false volta ao comportamento antigo: os protegidos
         * ficam cadastrados, porém inativos.
         */
        'flaresolverr_url' => env('FLARESOLVERR_URL', 'http://flaresolverr:8191'),
        'proxy_ativo' => (bool) env('PROWLARR_PROXY_ATIVO', true),
        'proxy_nome' => env('PROWLARR_PROXY_NOME', 'FlareSolverr'),
        'proxy_tag' => env('PROWLARR_PROXY_TAG', 'flaresolverr'),
        'proxy_indexadores' => $lista(
            env('PROWLARR_PROXY_INDEXADORES'),
            ['1337x', 'torrentgalaxy']
        ),
    ],
];
