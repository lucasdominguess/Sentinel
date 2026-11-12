# Agente de voz do Sentinel — Fase 0 (exploração e plano)

**Data:** 2026-11-11 · **Status:** aguardando aprovação · **Nenhum código escrito.**

---

## 1. O que encontrei (medido, não suposto)

### Ambiente
| Item | Valor |
| --- | --- |
| SO | Windows 11 Pro 10.0.26200 |
| CPU / RAM | AMD Ryzen 7 5700X (8 núcleos / 16 threads) · 15,9 GB |
| GPU | **NVIDIA GTX 1050 Ti, 4 GB**, driver 560.94 (CUDA 12.x). Pascal, compute capability 6.1 |
| Python | 3.11.1 (único instalado; `py -0p`). O venv do coletor também é 3.11.1 |
| Ferramentas | `ffmpeg` e `psql` (PG 16) no PATH · **sem** `espeak-ng` · **sem** `uv` |
| PostgreSQL | 16.4, `timezone = America/Sao_Paulo` |

### Banco (dev, consulta somente leitura)
- **53 ativos** monitorados (45 ações, 6 FIIs, 2 ETFs), não 43.
- **MXRF11 não está cadastrado.** O exemplo "como está o MXRF11 hoje?" hoje responderia "não acompanho esse ativo".
- `cotacoes`: 1.629 snapshots, de 21/10 a **06/11/2026 14:23** (última coleta no dev foi há 5 dias). `capturado_em` é `timestamp without time zone`, gravado no horário da B3.
- `cotacoes_diarias`: 64.014 fechamentos, 28/10/2021 → 06/11/2026, 53 ativos.
- `movimentacoes`: 12 compras, 12 ativos, nenhuma venda (ANIM3, BHIA3, BOVA11, COGN3, DIVO11, GARE11, GGRC11, PMAM3, VALE3, VGIR11, VGRI11, VVEO3). **BBAS3 não está na carteira** (está só no monitor).
- O coletor conecta como **`postgres` (superusuário)** e é o único papel além dos `pg_*`. Não existe usuário read-only.
- `ANTHROPIC_API_KEY` já existe no `.env` do Laravel.

### Divergências entre o pedido e o código
1. **Vendas já existem.** `movimentacoes` (compra e venda) é a fonte da verdade. Posição, preço médio, valorização e lucro realizado **não estão em tabela**: são calculados na hora pelo `LivroCarteira.php` (custo médio ponderado) e pelo `PosicaoResponseDTO` (arredondamento e variação do dia). O agente em Python terá que reproduzir essa regra (ver decisão D3).
2. **Preço:** último preço vem de `cotacoes` (mais recente por `capturado_em`); preço por data vem de `cotacoes_diarias.fechamento` (não do `fechamento_ajustado`), com o último pregão anterior em dia sem pregão.
3. **"Me resume o último relatório" não tem fonte.** O `pesquisa-ativo` (`~/.claude/agents/pesquisa-ativo.md`) devolve o relatório só no chat e é proibido de gravar arquivos (ver decisão D2).
4. **Fuso:** o Laravel está em UTC, mas o banco e o coletor estão em `America/Sao_Paulo`. O agente calcula "hoje" sempre em `America/Sao_Paulo` (com o pacote `tzdata`, que o Windows precisa para `zoneinfo`).
5. **"Quais ativos mais caíram na semana?"** não é coberto por nenhuma das tools sugeridas (o resumo da carteira olha só a carteira). Proponho a tool `get_market_movers` (seção 4).
6. **Nomenclatura:** o `CLAUDE.md` pede domínio em PT-BR, mas o pedido pede código em inglês. Como é um módulo separado, sigo o pedido: código em inglês. Tabelas e colunas continuam com os nomes reais em português dentro do SQL.

---

## 2. Stack confirmada (docs.pipecat.ai e PyPI lidos em 2026-11-11)

| Etapa | Escolha | Versão / detalhe | Situação no Windows |
| --- | --- | --- | --- |
| Orquestração | `pipecat-ai` | **1.15.0** (29/10/2026), **Python ≥ 3.11** (3.12 recomendado) | Python 3.11.1 serve. Versão fixada (`==1.15.0`) porque a API muda rápido: os argumentos `model=`, `language=` e `voice=` direto no construtor estão depreciados e passaram para `settings=Service.Settings(...)` |
| Transporte | `SmallWebRTCTransport` (`pipecat-ai[webrtc]`, aiortc) + runner (`pipecat-ai[runner]`) | `python bot.py -t webrtc` → **http://localhost:7860/client** (host `localhost` por padrão) | aiortc tem wheel para Windows. Microfone funciona em `localhost` sem HTTPS |
| VAD | `SileroVADAnalyzer` (no núcleo do Pipecat, ONNX) | `VADParams(confidence=0.7, start_secs=0.2, stop_secs=0.2)` | ok (onnxruntime) |
| Fim de turno | `LocalSmartTurnAnalyzerV3` (padrão do Pipecat desde 0.0.102) **ou** só VAD | configurável em `.env` | Suporte a pt-BR do Smart Turn não confirmado na doc: vou medir. Se atrasar ou cortar a fala, uso só o VAD com `stop_secs` de ~0,6 a 0,8 s |
| STT | `WhisperSTTService` (`pipecat-ai[whisper]`, faster-whisper **1.2.1**, CTranslate2 **4.9.0**) | `Settings(model="small", language=Language.PT)`, `device="cpu"`, `compute_type="int8"` | **Começo na CPU** (o 5700X dá conta). GPU opcional: a 1050 Ti roda `int8_float32` (float16 não existe na CC 6.1). No Windows, as DLLs do cuBLAS 12 e do cuDNN 9 vêm do pacote do Purfview (o caminho via pip a doc marca como "Linux only"). Isso fica para a Fase 3, se a latência pedir |
| LLM | `AnthropicLLMService` (`pipecat-ai[anthropic]`) | `ANTHROPIC_MODEL=claude-haiku-5-5` (troca para `claude-sonnet-5-5` só no `.env`), `max_tokens` baixo, `enable_prompt_caching=True` | ok |
| **TTS escolhido** | `edge-tts` **7.3.1**, voz **`pt-BR-FranciscaNeural`** (escolhida em 11/11 ouvindo as amostras) | Adaptador próprio `EdgeTTSService` (subclasse de `TTSService` do Pipecat), que faz streaming do MP3 e decodifica para PCM. Retry de até 3 tentativas em `NoAudioReceived` | **Online**: envia o texto das respostas para a Microsoft e não é API oficial. No teste, o 1º áudio chegou em ~0,75 s e houve 1 falha intermitente em ~4 chamadas |
| TTS reserva (offline) | `KokoroTTSService` (`pipecat-ai[kokoro]` → kokoro-onnx 0.6.1), voz `pf_dora` | `Settings(voice="pf_dora", language=Language.PT_BR)` | Testado no Windows: funciona sem MSI do espeak. Síntese a 0,26× o tempo real na CPU. Entra automaticamente se o edge-tts falhar 3 vezes, ou via `TTS_PROVIDER=kokoro` |
| — | Piper (`piper-tts 1.8.0`) | — | Testado e funciona (0,03× o tempo real), mas **não tem voz feminina pt-BR**. Descartado |
| Banco | `psycopg[binary]` 3 **síncrono** + `psycopg_pool`, chamado via `asyncio.to_thread` | sessão com `default_transaction_read_only=on` | No Windows, o psycopg assíncrono exige `SelectorEventLoop`, que conflita com o loop Proactor do uvicorn/aiortc. O pool síncrono numa thread evita isso |
| Config / log | `pydantic-settings`, `loguru` (já vem com o Pipecat), `rapidfuzz` (resolver), `tzdata` | — | ok |
| Testes | `pytest` + `pytest-asyncio` | — | Sem banco real: repositórios falsos em memória e fixtures |

**Teste de voz feito em 11/11** (`C:\Users\lukas\git_projetos\Python\tts`): Kokoro (3 vozes pt-BR, mais vozes emprestadas de outros idiomas e misturas), Piper (3 vozes masculinas) e edge-tts (Francisca e Thalita). Você escolheu a **Francisca (edge-tts)**.

### Orçamento de latência (estimativa; a Fase 1 vai medir)
| Etapa | Estimativa |
| --- | --- |
| Fim da fala → turno fechado (VAD 0,2 s + Smart Turn) | 0,3–0,6 s |
| Transcrição (`small` int8 na CPU, frase de 2–4 s) | 0,5–1,2 s |
| Primeiro token (Haiku, com cache de prompt) | 0,4–0,8 s |
| Primeiro áudio (edge-tts Francisca, medido: ~0,75 s; varia com a rede) | 0,6–1,0 s |
| **Total** | **~1,8–3,6 s**: o limite de cima passa do alvo de 2–3 s, então a transcrição precisa ficar na faixa baixa |

Com tool call, entra mais uma ida e volta ao LLM (~0,5–1 s) mais a consulta ao banco (< 50 ms). Para disfarçar, o agente fala uma frase curta antes de consultar ("deixa eu ver…"). Se a Fase 1 passar de 3 s, as alavancas em ordem são: modelo `base`, Whisper na GPU, só VAD em vez do Smart Turn, e por último um STT pago (Deepgram).

---

## 3. Estrutura de pastas proposta

Projeto separado na raiz do repositório, com venv próprio. **Não toca no coletor nem no Laravel.**

```
voice-agent/
├── .env.example            # versionado (ANTHROPIC_API_KEY=, VOICE_DB_*=, STT_*=, TTS_*=, ANTHROPIC_MODEL=…)
├── .gitignore              # .venv/, .env, logs/, __pycache__/, .pytest_cache/
├── README.md               # Fase 3: como instalar e rodar
├── requirements.txt        # pipecat-ai[webrtc,runner,whisper,kokoro,piper,anthropic]==1.15.0, psycopg…
├── bot.py                  # entrada: runner do Pipecat (`python bot.py -t webrtc`)
├── sql/
│   └── create_readonly_role.sql   # papel sentinel_voice com SELECT (você roda ou autoriza)
├── sentinel_voice/
│   ├── config.py           # Settings (pydantic-settings), lê voice-agent/.env
│   ├── logging_setup.py    # loguru + filtro que mascara segredos (sk-ant-…, senha)
│   ├── pipeline/
│   │   ├── builder.py      # monta transport → STT → user_agg → LLM → TTS → output → assistant_agg
│   │   ├── prompts.py      # system prompt pt-BR (regras de voz)
│   │   └── latency.py      # observer: fim da fala → transcrição → 1º token → 1º áudio (1 linha por turno)
│   ├── speech/
│   │   ├── stt_factory.py  # STT_PROVIDER=whisper (deepgram depois)
│   │   └── tts/
│   │       ├── base.py     # interface TextToSpeechProvider (ver abaixo)
│   │       ├── kokoro.py · piper.py   # (edge.py só se preciso)
│   │       └── factory.py  # TTS_PROVIDER=kokoro|piper
│   ├── tools/
│   │   └── registry.py     # FunctionSchema + handlers finos (validam args, chamam Service, serializam DTO)
│   ├── services/
│   │   ├── ticker_resolver.py
│   │   ├── market_service.py      # snapshot, performance, movers
│   │   ├── portfolio_service.py   # posição e resumo
│   │   ├── ledger.py              # porte fiel do LivroCarteira.php
│   │   └── report_service.py
│   ├── repositories/
│   │   ├── database.py            # pool read-only
│   │   ├── asset_repository.py    # acoes
│   │   ├── quote_repository.py    # cotacoes (última por ativo)
│   │   ├── daily_close_repository.py  # cotacoes_diarias
│   │   ├── movement_repository.py # movimentacoes
│   │   ├── collection_repository.py   # coletas (última execução)
│   │   └── report_repository.py   # arquivos .md (ver D2)
│   └── dtos/                      # dataclasses frozen: AssetSnapshot, Performance, Position, PortfolioSummary, Report, ResolveResult
└── tests/
    ├── fakes/                     # repositórios em memória
    └── unit/ test_ticker_resolver.py · test_ledger.py · test_market_service.py · test_portfolio_service.py · test_report_service.py · test_tool_handlers.py
```

**TTS atrás de interface (reaproveitável na opção 2):**
```python
class TextToSpeechProvider(Protocol):
    def create_realtime_service(self) -> TTSService: ...                  # tempo real: serviço nativo do Pipecat (streaming)
    async def synthesize(self, text: str) -> SynthesizedAudio: ...        # lote: PCM + sample_rate (a opção 2 converte em MP3)
```
Cada motor (Kokoro, Piper) implementa os dois métodos a partir da mesma config (voz, velocidade). O pipeline usa só `create_realtime_service()`. O briefing em MP3 da opção 2 vai usar só `synthesize()`. Na Fase 1 eu implemento os dois métodos para o motor escolhido.

---

## 4. Tools → tabelas reais

Todas são somente leitura. O handler não tem regra: resolve o ticker, chama o Service e devolve um DTO serializado com números crus, porque o LLM é quem transforma em fala. Todo retorno traz `data_as_of` (data e hora do dado) para o agente dizer "na última coleta, sexta às 14h23" quando o dado não for de hoje.

| Tool | Parâmetros | Fonte | Retorno |
| --- | --- | --- | --- |
| `get_asset_snapshot` | `ticker: str` (texto livre falado) | `acoes` + última `cotacoes` por `capturado_em` + última `coletas` | ticker, nome, tipo, `preco`, `variacao_dia`, `variacao_dia_pct`, `fechamento_anterior`, `abertura`, `minima_dia`, `maxima_dia`, `estado_mercado`, `capturado_em`, `is_today`, status da última coleta |
| `get_asset_performance` | `ticker`, `period ∈ {7d, 30d, 12m, ytd}` | `cotacoes_diarias.fechamento`: fechamento do último pregão ≤ (data de referência − período) contra o preço mais recente (`cotacoes` se for mais novo que o último fechamento) | preço inicial, preço final, datas, variação R$ e %, mínima e máxima do período. Ressalva: não inclui proventos |
| `get_market_movers` **(nova)** | `period ∈ {1d, 7d, 30d, 12m, ytd}`, `direction ∈ {up, down}`, `limit` (padrão 3, máx. 10), `asset_type?`, `scope ∈ {watchlist, portfolio}` | mesma regra da performance, em lote (uma query com `DISTINCT ON`/janela, sem N+1) | lista ordenada {ticker, nome, variação %} |
| `get_position` | `ticker` | `movimentacoes` do ativo → `ledger` (porte do `LivroCarteira`) + última `cotacoes` | quantidade, preço médio, total investido, preço atual, valor atual, valorização R$ e %, lucro realizado, variação do dia. Mesmo arredondamento do `PosicaoResponseDTO`. "Você não tem posição em X" quando zerado ou inexistente |
| `get_portfolio_summary` | — | todas as `movimentacoes` → `ledger` + últimas `cotacoes` | patrimônio, investido, valorização R$ e %, variação do dia, nº de posições, as 3 maiores altas e quedas (por valorização e por variação do dia), ativos sem cotação |
| `get_latest_report` | `ticker?` | pasta de relatórios (D2) | ticker, data, título, texto (cortado nas seções de resumo/conclusão, limite de ~6 mil caracteres) |

**Resolver de tickers** (`services/ticker_resolver.py`), carregado uma vez de `acoes` (cache com TTL):
1. **Normalização:** maiúsculas, sem acentos, espaços, pontos e hífens, sem o `.SA`. Números falados em pt-BR viram dígitos ("onze" → 11, "três" → 3, "quatro" → 4). Letras soletradas também ("eme xis erre efe" → MXRF).
2. **Exato** no código (`MXRF11`). Depois o **código-base** (`PETR` → PETR4 se for o único; `POMO` → ambíguo).
3. **Fuzzy** no código (`rapidfuzz`), com nota mínima **e** margem mínima sobre o segundo colocado.
4. **Nome:** match no `acoes.nome` normalizado mais um arquivo de apelidos editável (`aliases.toml`: "banco do brasil" → BBAS3, "petrobras" → PETR4, "magalu" → MGLU3, "marcopolo" → [POMO3, POMO4]).
5. O resultado é `Resolved(ticker)`, `Ambiguous(candidates)` ou `NotFound`. Se for ambíguo, a tool devolve os candidatos e o prompt manda **perguntar** em vez de chutar.

Casos reais de ambiguidade no seu banco, que já entram como testes: **VGIR11 × VGRI11** (os dois na carteira, a distância de edição é 2 e o nome dos dois é "Valora"), **POMO3 × POMO4** ("Marcopolo"), **BBAS3 × BBSE3** ("Banco do Brasil" × "BB Seguridade"). Também entra o **MXRF11** (não cadastrado, tem que dar `NotFound`).

O Whisper também recebe `hotwords` ou `initial_prompt` com os 53 tickers e nomes, para transcrever melhor "MXRF onze".

---

## 5. Comportamento de voz e segurança (resumo)

- System prompt em pt-BR com as regras do pedido: 2 a 4 frases, sem markdown nem emoji, números falados e arredondados, "não tenho esse dado", oferecer detalhar, sem recomendação de compra ou venda. Sempre dizer a data do dado quando não for de hoje.
- Erro na tool (banco fora, timeout) vira `{"error": "database_unavailable"}`, e o prompt manda dizer "não consegui acessar o banco agora". Nada de stack trace na fala.
- Interrupção (barge-in) já vem ligada no Pipecat. As tools usam `cancel_on_interruption=True`.
- Use fone de ouvido nos testes. O navegador tem cancelamento de eco, mas no alto-falante o bot pode se ouvir e se interromper sozinho.
- `voice-agent/.env` próprio (o `.gitignore` da raiz já ignora `.env` em qualquer pasta) e `.env.example` versionado. O log nunca imprime variáveis de ambiente nem a DSN, e um filtro mascara `sk-ant-…`.
- O servidor escuta só em `localhost:7860`.
- O texto dos relatórios vem da web (via pesquisa-ativo). Ele entra no contexto como dado, não como instrução. Risco baixo, porque todas as tools são somente leitura.

---

## 6. Riscos

| # | Risco | Mitigação |
| --- | --- | --- |
| R1 | edge-tts é online e não oficial: pode falhar, ficar lento ou parar de funcionar, e o texto das respostas (com valores da carteira) vai para a Microsoft | Retry + troca automática para o Kokoro `pf_dora` (offline) dentro do mesmo turno. A latência do edge-tts entra no log. O texto já é enviado à Anthropic de qualquer forma |
| R2 | Latência acima de 3 s na CPU | Medir por etapa. Alavancas: `base`, GPU int8_float32, só VAD, Deepgram |
| R3 | Regra da carteira duplicada em Python pode divergir do PHP | Porte linha a linha do `LivroCarteira` e do arredondamento do `PosicaoResponseDTO`, com testes espelhando as regras do README §3.1. Na Fase 2, um script de paridade que compara com `MovimentacaoService::posicoes()` (via `php artisan tinker < /dev/null`, só leitura) |
| R4 | Dados do dev parados em 06/11 | O agente sempre fala a data do dado. Rodar o coletor no dev é com você |
| R5 | Transcrição errada de tickers | hotwords + resolver com fuzzy + pergunta de volta |
| R6 | Smart Turn sem suporte bom a pt-BR | Estratégia de fim de turno configurável (smart_turn ou vad) |
| R7 | API do Pipecat muda | Versão fixada em 1.15.0, só `settings=` (nada depreciado), imports conferidos por um smoke test |
| R8 | Hoje o banco só tem o superusuário | Papel `sentinel_voice` só com `SELECT` + sessão read-only. Até ele existir, conexão separada com `default_transaction_read_only=on` |
| R9 | Proventos fora da rentabilidade (igual ao site) | O agente diz "variação de preço" e não "rendimento total" |

---

## 7. Decisões que preciso de você

- **D1 — Local do módulo:** `voice-agent/` na raiz do repositório, com venv Python 3.11 próprio (sem instalar o 3.12). Ok?
- **D2 — Onde guardar os relatórios (`get_latest_report`):**
  - (a) **Recomendado:** pasta de markdown fora do repo, configurável em `REPORTS_DIR` (ex.: `C:\Users\lukas\Documents\Sentinel\relatorios\{TICKER}\AAAA-MM-DD.md`, com front matter `ticker`/`data`). Eu ajusto o `~/.claude/agents/pesquisa-ativo.md` para gravar lá (hoje ele é proibido de gravar arquivos).
  - (b) Pasta no Brain do Obsidian.
  - (c) Nada por enquanto: a tool responde "ainda não tenho relatórios salvos".
- **D3 — Posição e valorização:** portar o `LivroCarteira` para Python com testes de paridade (recomendado), **ou** expor um endpoint read-only no Laravel (isso mexe no site, que o pedido proíbe).
- **D4 — Usuário read-only:** eu crio o `sql/create_readonly_role.sql` e **você roda** (é DDL como superusuário), ou autoriza que eu rode?
- **D5 — MXRF11:** você cadastra no site (`/adicionar`) e roda o coletor para o teste de aceite, ou o aceite usa um FII que já está no banco (ex.: KNCR11)?
- **D6 — TTS:** ~~ordem Kokoro → Piper → edge-tts~~ **Decidido em 11/11: edge-tts com a voz Francisca.** O Kokoro `pf_dora` fica como reserva offline. Amostras e scripts em `C:\Users\lukas\git_projetos\Python\tts`.
