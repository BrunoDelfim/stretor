#!/bin/sh
#
# Supervisor do media-service.
#
# O `node --watch` reinicia a aplicação quando um arquivo muda, mas **não**
# quando o processo morre: ele imprime "Failed running" e fica parado esperando
# a próxima alteração. Numa máquina de 8 GB o kernel mata o maior consumidor da
# memória — e aqui esse é o nó com o WebTorrent e o FFmpeg. O resultado era o
# serviço inteiro fora do ar depois de um OOM, sem volta até alguém tocar num
# arquivo: o player tentava todas as fontes, recebia conexão recusada e anunciava
# "nenhuma fonte encontrada" — com as fontes boas.
#
# Este laço devolve o que importa: o app cai, ele volta em dois segundos. O hot
# reload fica de fora de propósito (o `--watch` não sai do lugar quando o filho
# morre), e quem edita o serviço usa `docker compose restart media-service`.
set -u

cd /app

while true; do
  node src/index.js
  codigo=$?

  echo "[supervisor] media-service saiu (código $codigo); reiniciando em 2s" >&2

  sleep 2
done
