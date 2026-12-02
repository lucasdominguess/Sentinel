# Sentinel — resumo do projeto

> Documento de contexto para outra IA. Resume o propósito, o funcionamento, as rotinas
> agendadas e a estrutura de tabelas. Detalhes completos no `README.md` da raiz.

---

## 1. Para que existe

O Sentinel é um **painel pessoal de renda variável da B3** (ações, FIIs e ETFs) e da
**carteira de investimentos** do dono. Ele substitui a planilha e responde três perguntas:

1. Como estão hoje os ativos que eu acompanho?
2. Quanto vale a minha carteira e quanto ela rendeu?
3. Como ela estava (e como se saiu) em qualquer dia do passado?

Uso pessoal: não há multiusuário nem autenticação nas telas.

---

## 2. Como funciona (arquitetura)

```
Yahoo Finance ──► Coletor Python (cron do servidor) ──► PostgreSQL "SENTINEL" ◄── Laravel 12
                                                                                   ├─ Painel web (Blade)
                                                                                   ├─ API REST (/api)
                                                                                   └─ Banner no Telegram (scheduler)
```

- **Coletor Python** (`scripts/python/`, libs `yfinance` + `psycopg2`): é o **único que escreve
  cotações**. Grava snapshots intradia, fechamentos diários e um log de cada execução.
- **Laravel 12 / PHP 8.2** no mesmo banco: **lê** as cotações e é dono das **movimentações**
  (compras e vendas). Painel server-rendered em Blade, com CSS/JS próprios por tela (sem
  framework JS, sem Tailwind), e uma API REST JSON.
- **Nada derivado é gravado.** Posição, preço médio, valorização, foto de um dia passado e
  evolução do patrimônio são **calculados na hora** a partir de `movimentacoes` (cotas por data)
  e `cotacoes_diarias` (preço por data). Corrigir uma compra antiga corrige todo o histórico.
- Fluxo do backend: `FormRequest → DTO → Service → Repository → ResponseDTO`, com interfaces em
  `app/Contracts` vinculadas no `AppServiceProvider`. Domínio nomeado em português.

---

## 3. Funcionalidades

| Tela / recurso | Rota | O que faz |
| --- | --- | --- |
| Monitores | `/`, `/fiis`, `/etfs` | Cards por ativo: preço, variação, sparkline intradia, faixa do dia, status da última coleta, busca, ordenação, grade/lista, tema claro/escuro |
| Detalhe do ativo | `/acoes/{acao}` | Gráfico de ~2 anos de fechamentos + fundamentos (52 semanas, volume, DY, P/L, último provento) |
| Meus ativos | `/carteira` | Posição consolidada (valor, custo, valorização, variação do dia, alocação em donut). Calendário "Posição em" mostra a **foto da carteira no fechamento de qualquer dia** (`?data=`) |
| Evolução do patrimônio | `/carteira/evolucao` | Período (semana, mês, ano, 12 meses, personalizado): patrimônio inicial/final, aportes líquidos, ganho de mercado, rentabilidade TWR, lucro realizado, gráfico dia a dia e contribuição por ativo |
| Análise | `/carteira/analise` | Resumo diário/semanal/mensal (o mesmo que vai ao Telegram), maiores altas/quedas e prévia do banner SVG |
| Movimentações | `/movimentacoes` | Registrar/editar/excluir compras e vendas, com validação de saldo |
| Ferramentas | `/calculo-cotas`, `/porcentagem` | Distribui um aporte em cotas; calculadoras de porcentagem |
| Cadastro | `/adicionar`, `/cadastro/ativos` | Cadastra ticker (ex.: `VALE3.SA`) e tipo; CRUD dos ativos |
| API REST | `/api/acao`, `/api/movimentacao` | CRUD de ativos e movimentações, séries intradia (`/cotacoes`) e diária (`/historico`) |

---

## 4. Regras de negócio principais

- **Custo médio ponderado** (`app/Services/Carteira/LivroCarteira.php`): compra soma cotas e
  custo; venda baixa cotas ao preço médio vigente (o preço médio **não muda**) e gera **lucro
  realizado** = `(preço de venda − preço médio) × cotas`.
- **Ordem do livro:** data → compras antes de vendas no mesmo dia → id.
- **Validação de saldo** (`MovimentacaoService::validarSaldo`): em registrar, editar e excluir,
  simula a operação; nenhuma venda pode deixar o saldo negativo **em data nenhuma**.
- **Preço por data:** `fechamento` (preço de tela) de `cotacoes_diarias`, **não** o ajustado.
  Dia sem pregão usa o último pregão anterior. "Ao vivo" usa a última linha de `cotacoes`.
- **Evolução:** ganho de mercado = valor final − valor inicial − (compras − vendas).
  Rentabilidade TWR diária = `(valor + resgates) / (valor anterior + aportes) − 1`
  (compras contam do início do dia, vendas até o fim).

---

## 5. Rotinas automáticas

### 5.1 Coleta de cotações — cron do servidor (Python)

Não usa o scheduler do Laravel. Crontab de produção (fuso `America/Sao_Paulo`, com `flock`
para não haver duas coletas simultâneas):

```cron
*/30 10-19 * * 1-5  flock -n /tmp/sentinel-collect.lock  .venv/bin/python fetch_stocks.py
```

- A cada 30 min, das 10h às 19h30, em dias úteis. A última execução (após o fechamento da B3)
  grava o fechamento definitivo do dia.
- *Obs.:* parte da documentação antiga fala em "a cada 15 min"; o crontab documentado em
  `scripts/python/README.md` é de 30 min.

Cada execução de `fetch_stocks.py`:
1. Abre uma linha em `coletas` (`fim` nulo = em andamento).
2. Para cada ativo com `ativo = true`: grava um snapshot em `cotacoes` e faz upsert do mês
   corrente em `cotacoes_diarias` (isso também tapa buracos sozinho).
3. Fecha a linha em `coletas` com contadores de sucesso/falha.

Outros scripts (manuais):

| Script | Uso |
| --- | --- |
| `backfill_history.py --period=5y` | Carga histórica de `cotacoes_diarias` para ativo novo (idempotente) |
| `export_sync.py` (dev) / `import_sync.py` (servidor) | Leva ativos e movimentações do dev para produção por CSV, referenciando o ativo pelo ticker |

### 5.2 Análise da carteira no Telegram — scheduler do Laravel

Comando `php artisan carteira:analise-telegram {dia|semana|mes}`: gera um banner (SVG em
Blade → PNG via `rsvg-convert`) e envia por `sendPhoto` com o resumo na legenda (sem
conversor, envia só texto). Antes de ler os fechamentos, espera até 10 min se houver coleta
em andamento. Opções: `--data=`, `--dry-run`, `--texto`, `--sem-espera`.

Agenda em `routes/console.php` (fuso da B3, `withoutOverlapping`), disparada por
`* * * * * php artisan schedule:run`:

| Rotina | Quando | Período analisado |
| --- | --- | --- |
| `analise-telegram-diaria` | dias úteis, 19h45 (não envia em feriado) | último pregão |
| `analise-telegram-semanal` | sextas, 19h50 | segunda a sexta |
| `analise-telegram-mensal` | último dia do mês, 19h55 | dia 1 ao último dia |

Todas rodam depois da última coleta do dia (19h30).

---

## 6. Estrutura de tabelas (PostgreSQL)

```
acoes 1 ──< cotacoes            (snapshots intradia)
acoes 1 ──< cotacoes_diarias    (um fechamento por pregão)
acoes 1 ──< movimentacoes       (compras e vendas)
coletas                         (independente: log do coletor)
```

### `acoes` — cadastro dos ativos
| Coluna | Descrição |
| --- | --- |
| `id` | PK |
| `ticker` (único) | Código Yahoo, ex.: `VALE3.SA` |
| `nome`, `setor`, `segmento`, `moeda` | Metadados (preenchidos pelo coletor) |
| `tipo` | `acao` \| `fii` \| `etf` |
| `ativo` | Se o coletor monitora o ativo |

Escrita: cadastro (Laravel) e coletor (upsert por ticker, sem sobrescrever `tipo`/`ativo`).

### `cotacoes` — snapshots intradia
Uma linha por ativo por execução do coletor. Índice `(acao_id, capturado_em)`.

| Grupo | Colunas |
| --- | --- |
| Preço | `preco`, `fechamento_anterior`, `abertura`, `minima_dia`, `maxima_dia`, `variacao_dia`, `variacao_dia_pct` |
| Faixas | `minima_52s`, `maxima_52s`, `minima_mes`/`minima_mes_data`, `maxima_mes`/`maxima_mes_data` |
| Mercado | `volume`, `volume_medio`, `valor_mercado`, `dividend_yield`, `preco_lucro` |
| Proventos | `ultimo_dividendo`, `ultimo_dividendo_data` |
| Contexto | `estado_mercado`, `capturado_em` |

Escrita: só o coletor.

### `cotacoes_diarias` — fechamento diário
Uma linha por ativo por pregão, único em `(acao_id, data)`: `abertura`, `maxima`, `minima`,
`fechamento` (preço de tela), `fechamento_ajustado` (por proventos/desdobramentos), `volume`.
Produção tem ~5 anos de histórico. Escrita: só o coletor (backfill + mês corrente a cada coleta).

### `coletas` — log de execução do coletor
| Coluna | Descrição |
| --- | --- |
| `origem` | `coleta` ou `backfill` |
| `inicio`, `fim` | `fim` nulo = execução não terminou |
| `ativos_ok`, `ativos_falha`, `registros` | Contadores |
| `erro` | Mensagem do erro que abortou |

Escrita: só o coletor. Lida pelos monitores (status/alerta) e pelo comando do Telegram (espera).

### `movimentacoes` — livro da carteira (fonte da verdade)
| Coluna | Descrição |
| --- | --- |
| `acao_id` | FK para `acoes` (cascade on delete) |
| `tipo` | `compra` \| `venda` |
| `preco` | Preço unitário |
| `quantidade` | Sempre positiva; o `tipo` dá o sentido |
| `total` | `preco × quantidade` (calculado no Service) |
| `data` | Data da operação (nunca futura) |

Índice `(acao_id, data)`. Substituiu a antiga tabela `aportes`. Escrita: telas/API do Laravel
e `import_sync.py`.

As demais tabelas (`users`, `sessions`, `cache`, `jobs`, `failed_jobs`…) são do framework/template
e não são usadas pelo Sentinel.

---

## 7. Limitações conhecidas

- Proventos e desdobramentos ainda não entram no livro (rentabilidade mede só preço).
- Laravel em UTC e coletor no horário da B3: entre 21h e 0h o "hoje" do Laravel já é amanhã.
- Suíte de testes não sobe (classe `MakeService` duplicada em `MakeDTO.php`) e não há testes do
  domínio; `phpunit.xml` usa SQLite, mas há consultas específicas do Postgres.
- Código herdado do template `dtic/php-skeleton` sem uso (SIGA/SOAP, LDAP, Socialite, DomPDF, Excel, JWT).
