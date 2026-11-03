import axios from 'axios'
import { useApiStore } from '@/stores/api'
import { BASE_MOVIES, BASE_SESSAO, TIMEOUT_REQUISICAO_MS } from '@/constants/api'

/**
 * Camada isolada de acesso ao fluxo de reprodução.
 *
 * São dois backends diferentes: a busca de fontes fala com a API Laravel, e a
 * sessão de streaming fala com o media-service. As views nunca chamam axios
 * diretamente — sempre passam por aqui.
 */
function clienteApi() {
  const api = useApiStore()

  return axios.create({
    baseURL: `${api.baseUrl}${BASE_MOVIES}`,
    timeout: TIMEOUT_REQUISICAO_MS,
  })
}

function clienteMedia() {
  const api = useApiStore()

  return axios.create({
    baseURL: api.mediaServiceUrl,
    timeout: TIMEOUT_REQUISICAO_MS,
  })
}

export const streamingService = {
  /**
   * Fontes de torrent disponíveis para o filme, já ordenadas por prioridade
   * (dublado em PT-BR primeiro).
   *
   * Os metadados do filme vão junto como query string de propósito: o backend
   * tenta o catálogo primeiro, mas quando o TMDB está fora do ar ou sem chave
   * ele reaproveita o que veio daqui e a busca de fontes continua funcionando.
   *
   * Devolve também o `mensagem` da resposta: é o aviso que o overlay mostra
   * quando a lista volta vazia, e sem ele o usuário não teria como distinguir
   * "não existe release para este filme" de "falta configurar o sistema".
   */
  async buscarFontes(filme) {
    const { data } = await clienteApi().get(`/${filme.id}/fontes`, {
      params: {
        titulo: filme.titulo,
        titulo_original: filme.titulo_original,
        ano: filme.ano,
        imdb_id: filme.imdb_id,
        // Só vão quando a reprodução é de um episódio de série. No filme ficam
        // indefinidos e o axios simplesmente omite da query string.
        temporada: filme.temporada,
        episodio: filme.episodio,
      },
    })

    return {
      fontes: data.data?.fontes ?? [],
      mensagem: data.data?.mensagem ?? null,
    }
  },

  /**
   * Cria uma sessão de reprodução para a fonte escolhida.
   *
   * O media-service responde na hora com o id; a conexão e a conversão seguem
   * em segundo plano e são acompanhadas por `statusSessao`.
   *
   * `temporada` e `episodio` só são enviados quando a reprodução é de um
   * episódio. Eles deixam o media-service apto a escolher o arquivo certo dentro
   * de um pack de temporada (torrent com todos os episódios). No fluxo de filme
   * ficam de fora e a escolha continua sendo o maior vídeo do torrent.
   */
  async criarSessao(magnet, filmeId, temporada = null, episodio = null) {
    const corpo = {
      magnet,
      filme_id: filmeId,
    }

    if (temporada && episodio) {
      corpo.temporada = temporada
      corpo.episodio = episodio
    }

    const { data } = await clienteMedia().post(`${BASE_SESSAO}`, corpo)

    return data
  },

  /**
   * Cria uma sessão de reprodução a partir de um link direto (MP4/HLS).
   *
   * É o caminho das fontes que não passam por torrent: o backend oferece a URL de
   * streaming direto, achada pelo provedor antes das raspagens de torrent, e o
   * media-service a converte para HLS. O contrato de acompanhamento é o mesmo de
   * `criarSessao` — o overlay consulta o status do mesmo jeito e nem precisa saber
   * de onde veio o vídeo.
   */
  async criarSessaoDireta(url, filmeId, temporada = null, episodio = null) {
    const corpo = {
      url,
      filme_id: filmeId,
    }

    if (temporada && episodio) {
      corpo.temporada = temporada
      corpo.episodio = episodio
    }

    const { data } = await clienteMedia().post(`${BASE_SESSAO}-direta`, corpo)

    return data
  },

  /**
   * Avisa o backend que a fonte tocou o título até o fim.
   *
   * É o caminho de volta do playback para a busca: o backend guarda a fonte como
   * comprovada e a devolve na frente da fila na próxima abertura deste título,
   * poupando o usuário do tentativa-e-erro que já foi pago uma vez. Vão junto as
   * legendas com que a fonte tocou — sem elas, reoferecer uma fonte legendada
   * tocaria o áudio original sem legenda nenhuma.
   *
   * `temporada` e `episodio` só entram quando a reprodução é de um episódio: é
   * por eles que a comprovada é achada de volta, e mandar os dois no filme faria
   * o histórico procurar a fonte na chave errada.
   */
  async reportarFonteReproduzida(fonte, filme) {
    const corpo = {
      fonte_id: fonte.id,
      tipo: fonte.tipo ?? 'torrent',
      titulo: fonte.titulo,
      qualidade: fonte.qualidade,
      tamanho: fonte.tamanho,
      idioma: fonte.idioma,
      provedor: fonte.provedor,
      provedor_rotulo: fonte.provedor_rotulo,
      seeds: fonte.seeds,
      peers: fonte.peers,
      magnet: fonte.magnet,
      stream: fonte.stream,
      legendas: fonte.legendas,
    }

    if (filme.temporada && filme.episodio) {
      corpo.temporada = filme.temporada
      corpo.episodio = filme.episodio
    }

    await clienteApi().post(`/${filme.id}/fontes/reproduzida`, corpo)
  },

  /**
   * Estado atual da sessão (conectando, convertendo, pronto ou erro).
   *
   * O 404 é traduzido para um estado próprio em vez de subir como exceção. Ele
   * significa que a sessão não existe mais no media-service — o processo
   * reiniciou (o mapa de sessões é em memória) ou a sessão foi encerrada por
   * outro caminho. Sem essa distinção o chamador tratava o 404 como falha
   * pontual de rede e continuava consultando um id morto para sempre, deixando
   * o overlay preso no spinner.
   */
  async statusSessao(sessaoId) {
    try {
      const { data } = await clienteMedia().get(`${BASE_SESSAO}/${sessaoId}/status`)

      return data
    } catch (falha) {
      if (falha?.response?.status === 404) {
        return { status: 'inexistente' }
      }

      throw falha
    }
  },

  /**
   * Pede ao media-service que reposicione a conversão para um tempo alvo.
   *
   * Só faz sentido quando o alvo cai além do trecho já convertido: o serviço
   * descarta os segmentos antigos e recomeça a conversão no ponto pedido. A
   * resposta traz o `tempo_base`, que indica onde o novo zero da playlist está no
   * filme — o player usa isso para acertar a duração exibida.
   */
  async solicitarSeek(sessaoId, tempo) {
    const { data } = await clienteMedia().post(`${BASE_SESSAO}/${sessaoId}/seek`, {
      tempo,
    })

    return data
  },

  /**
   * Descarta o pack já assistido, mantendo a sessão de pé.
   *
   * Chamado quando o título chega ao fim: o download — a parte que ocupa
   * gigabytes — sai do disco na hora, sem esperar o usuário fechar o player.
   */
  async liberarDownload(sessaoId) {
    await clienteMedia().post(`${BASE_SESSAO}/${sessaoId}/liberar`)
  },

  /** Encerra a sessão e libera o torrent e a conversão no servidor. */
  async encerrarSessao(sessaoId) {
    await clienteMedia().delete(`${BASE_SESSAO}/${sessaoId}`)
  },

  /**
   * Encerra a sessão no instante em que a página vai embora.
   *
   * `onUnmounted` não roda quando a aba é fechada, recarregada ou o celular
   * bloqueia a tela — e sem este aviso a sessão ficava viva (com o pack baixado
   * no disco) até a varredura de inatividade, vinte minutos depois. O
   * `keepalive` é o que permite a requisição terminar de sair mesmo com a
   * página morrendo; não esperamos resposta porque não há mais tela para
   * mostrar erro.
   *
   * Devolve `false` quando não há sessão para encerrar, para o chamador saber
   * que nada foi enviado.
   */
  encerrarSessaoAoFechar(sessaoId) {
    if (!sessaoId) return false

    const api = useApiStore()
    const url = `${api.mediaServiceUrl}${BASE_SESSAO}/${sessaoId}`

    try {
      fetch(url, { method: 'DELETE', keepalive: true }).catch(() => {})
    } catch {
      // Navegador antigo sem `keepalive`: a varredura de inatividade cobre.
    }

    return true
  },

  /**
   * Monta a URL absoluta da playlist HLS.
   *
   * O status devolve o caminho no formato interno do Express
   * (`/api/media/sessao/<id>/playlist.m3u8`), mas a base do media-service já
   * aponta para o prefixo público (`/media` ou `http://localhost/media`).
   * Precisamos remover o prefixo interno para não duplicá-lo na URL final.
   *
   * A URL é validada antes de sair daqui: se o prefixo público não estiver
   * presente, o hls.js resolveria os caminhos relativos contra a origem do
   * frontend e o Nginx entregaria o `index.html` — o navegador passava a baixar
   * imagens em vez dos segmentos. Melhor falhar cedo e deixar o fluxo tentar a
   * próxima fonte.
   */
  urlPlaylist(caminho) {
    if (!caminho) return null

    const api = useApiStore()
    const url = `${api.mediaServiceUrl}${caminho.replace(/^\/api\/media/, '')}`

    if (!/\/media\/sessao\/[^/]+\/playlist\.m3u8$/.test(url)) {
      console.error('[streaming] URL de playlist inválida:', url)
      return null
    }

    return url
  },

  /**
   * Monta a URL do conversor de legendas do backend.
   *
   * O fallback legendado anexa às fontes uma lista de legendas cujo `url` é o
   * arquivo de origem (SRT). O navegador não lê SRT num `<track>`, então o
   * `src` da faixa aponta para este endpoint, que baixa, converte para WebVTT e
   * devolve no formato que o Plyr consome. O endpoint é servido pelo mesmo
   * backend das fontes, então a URL sai relativa à base da API.
   */
  urlLegenda(url) {
    if (!url) return null

    const api = useApiStore()

    return `${api.baseUrl}${BASE_MOVIES}/legenda?url=${encodeURIComponent(url)}`
  },
}
