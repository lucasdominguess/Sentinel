<?php

use App\Services\AnaliseCarteiraService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ---------------------------------------------------------------------------
// Coleta diária
// ---------------------------------------------------------------------------
// A coleta NÃO é agendada pelo scheduler do Laravel. Ela roda direto no cron
// do servidor, chamando o script Python pelo interpretador do venv — veja o
// passo a passo e a janela de execução em scripts/python/README.md.
//
// Exemplo de entrada no crontab (dias úteis, de 30 em 30 min, fuso da B3):
//   CRON_TZ=America/Sao_Paulo
//   [*/30] 10-19 * * 1-5  /caminho/scripts/python/.venv/bin/python  /caminho/scripts/python/fetch_stocks.py

// ---------------------------------------------------------------------------
// Análise da carteira no Telegram (scheduler do Laravel)
// ---------------------------------------------------------------------------
// Precisa de UMA linha no crontab do servidor rodando o scheduler a cada minuto:
//   * * * * * cd /caminho/Sentinel && php artisan schedule:run >> /dev/null 2>&1
//
// Horários no fuso da B3, depois da última coleta do dia (19h30 no cron do Python):
// o comando ainda espera uma coleta em andamento terminar antes de ler os fechamentos.
// Cada rotina é independente — numa sexta que é fim de mês saem os três banners.
//   diária   dias úteis às 19h45 (não envia em feriado: dia sem pregão)
//   semanal  sextas às 19h50 — segunda a sexta da semana
//   mensal   último dia do mês às 19h55 — do dia 1 ao último dia (até o último pregão)

Schedule::command('carteira:analise-telegram dia')
    ->name('analise-telegram-diaria')
    ->weekdays()->at('19:45')
    ->timezone(AnaliseCarteiraService::FUSO)
    ->withoutOverlapping(30);

Schedule::command('carteira:analise-telegram semana')
    ->name('analise-telegram-semanal')
    ->fridays()->at('19:50')
    ->timezone(AnaliseCarteiraService::FUSO)
    ->withoutOverlapping(30);

Schedule::command('carteira:analise-telegram mes')
    ->name('analise-telegram-mensal')
    ->lastDayOfMonth('19:55')
    ->timezone(AnaliseCarteiraService::FUSO)
    ->withoutOverlapping(30);

// ---------------------------------------------------------------------------
// Cotações da carteira no Telegram após cada coleta (scheduler do Laravel)
// ---------------------------------------------------------------------------
// Roda a cada minuto na janela das coletas e só envia quando acha uma coleta nova
// concluída (log `coletas`): uma imagem por coleta, até ~1 min depois do fim dela.
// Não envia coleta em andamento, abortada, manual de poucos tickers, backfill nem
// em feriado (sem pregão REGULAR no dia). O marcador da última coleta tratada fica em
// storage/app/private/telegram/cotacoes-carteira.json.
// Desligada por padrão: TELEGRAM_COTACOES_CARTEIRA_ENABLED=true no .env liga o envio.
// Em segundo plano para não atrasar as rotinas da análise no mesmo schedule:run.

Schedule::command('carteira:cotacoes-telegram')
    ->name('cotacoes-carteira-telegram')
    // timezone() antes de between(): o between() fixa a janela com o fuso do momento da chamada
    ->timezone(AnaliseCarteiraService::FUSO)
    ->weekdays()->everyMinute()->between('10:00', '20:10')
    ->withoutOverlapping(10)
    ->runInBackground()
    ->when(fn () => (bool) config('services.telegram.cotacoes_carteira'));
