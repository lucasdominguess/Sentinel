<?php

namespace App\Console\Commands;

use App\Contracts\Services\AnaliseCarteiraServiceInterface;
use App\Contracts\Services\ColetaServiceInterface;
use App\Contracts\Services\TelegramServiceInterface;
use App\Services\AnaliseCarteiraService;
use App\Services\Telegram\BannerAnalise;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envia o banner da análise da carteira para o Telegram. Agendado em routes/console.php
 * (diária nos dias úteis, semanal na sexta, mensal no último dia do mês), mas roda à mão
 * também — com --dry-run só gera o PNG/SVG em storage/app/telegram.
 */
class EnviarAnaliseTelegram extends Command
{
    protected $signature = 'carteira:analise-telegram
                            {periodo=dia : dia | semana | mes}
                            {--data= : data de referência (Y-m-d); padrão: hoje no fuso da B3}
                            {--dry-run : gera o banner e mostra a legenda, sem enviar}
                            {--texto : envia só a mensagem em texto, sem imagem}
                            {--sem-espera : não espera uma coleta em andamento terminar}';

    protected $description = 'Gera o banner da análise diária, semanal ou mensal da carteira e envia para o Telegram';

    // Coleta em andamento há mais que isso é considerada morta (fim nulo para sempre)
    private const COLETA_MAX_MINUTOS = 15;
    private const ESPERA_MAX_SEGUNDOS = 600;

    public function handle(
        AnaliseCarteiraServiceInterface $analises,
        ColetaServiceInterface $coletas,
        TelegramServiceInterface $telegram,
        BannerAnalise $banner,
    ): int {
        $periodo = $this->argument('periodo');
        if (!isset(AnaliseCarteiraService::PERIODOS[$periodo])) {
            $this->error('Período inválido: use dia, semana ou mes.');
            return self::INVALID;
        }

        $hoje = AnaliseCarteiraService::hoje();
        $data = $this->option('data') ?: $hoje;
        $valida = Carbon::canBeCreatedFromFormat($data, '!Y-m-d') && Carbon::createFromFormat('!Y-m-d', $data)->format('Y-m-d') === $data;
        if (!$valida || $data > $hoje) {
            $this->error('Data inválida (use Y-m-d, até hoje).');
            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');
        if (!$dryRun && !$telegram->configurado()) {
            $this->error('Telegram não configurado: defina TELEGRAM_BOT_TOKEN e TELEGRAM_CHANNEL_ID no .env.');
            return self::FAILURE;
        }

        if ($data === $hoje && !$this->option('sem-espera')) {
            $this->aguardarColeta($coletas);
        }

        $analise = $analises->analise($periodo, $data);

        if ($analise['vazio']) {
            $this->info("Sem pregões no período ({$analise['de']} a {$analise['ate']}) — nada a enviar.");
            return self::SUCCESS;
        }

        // A diária só sai em dia de pregão: em feriado a análise cairia no pregão anterior,
        // que já foi enviado
        if ($periodo === 'dia' && $analise['pregao'] !== $data) {
            $this->info("{$data} não teve pregão (último: {$analise['pregao']}) — nada a enviar.");
            return self::SUCCESS;
        }

        $legenda = $banner->legenda($analise);
        $png = null;

        if (!$this->option('texto')) {
            try {
                $png = $banner->png($analise, storage_path('app/telegram'));
                $this->line("Banner: {$png}");
            } catch (Throwable $e) {
                $this->warn($e->getMessage());
                Log::warning('carteira:analise-telegram: banner não gerado, enviando texto.', ['erro' => $e->getMessage()]);
            }
        }

        if ($dryRun) {
            $this->newLine();
            $this->line($png ? $legenda : $banner->texto($analise));
            $this->info('Dry-run: nada foi enviado.');
            return self::SUCCESS;
        }

        try {
            $png ? $telegram->enviarFoto($png, $legenda) : $telegram->enviarTexto($banner->texto($analise));
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            Log::error('carteira:analise-telegram: falha no envio.', ['periodo' => $periodo, 'data' => $data, 'erro' => $e->getMessage()]);
            return self::FAILURE;
        }

        $this->info("Análise {$periodo} de {$data} enviada" . ($png ? ' (banner).' : ' (texto).'));
        return self::SUCCESS;
    }

    // A última coleta do dia (cron do Python) pode estar gravando o fechamento agora
    private function aguardarColeta(ColetaServiceInterface $coletas): void
    {
        $inicio = time();

        while (time() - $inicio < self::ESPERA_MAX_SEGUNDOS) {
            $ultima = $coletas->ultima();
            $emAndamento = $ultima && !$ultima->concluida && $ultima->inicio
                && Carbon::parse($ultima->inicio)->diffInMinutes(now(), true) < self::COLETA_MAX_MINUTOS;

            if (!$emAndamento) {
                return;
            }

            $this->line('Coleta em andamento; aguardando terminar...');
            sleep(20);
        }

        $this->warn('A coleta não terminou a tempo; seguindo com os dados disponíveis.');
    }
}
