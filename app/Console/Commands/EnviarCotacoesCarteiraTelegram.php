<?php

namespace App\Console\Commands;

use App\Contracts\Services\CotacoesCarteiraServiceInterface;
use App\Contracts\Services\TelegramServiceInterface;
use App\Services\Telegram\BannerCotacoesCarteira;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envia ao Telegram a imagem das cotações da carteira na última coleta concluída.
 * Agendado a cada minuto em routes/console.php (liga com TELEGRAM_COTACOES_CARTEIRA_ENABLED):
 * só envia quando há coleta nova, uma vez por coleta. Com --dry-run só gera o PNG/SVG
 * em storage/app/telegram, sem enviar nem gravar o marcador.
 */
class EnviarCotacoesCarteiraTelegram extends Command
{
    protected $signature = 'carteira:cotacoes-telegram
                            {--coleta= : id da coleta; padrão: a última concluída de hoje}
                            {--dry-run : gera o banner e mostra a legenda, sem enviar nem gravar o marcador}
                            {--texto : envia só a mensagem em texto, sem imagem}
                            {--forcar : ignora o marcador e as regras de feriado e de coleta parcial}';

    protected $description = 'Gera a imagem das cotações da carteira na última coleta e envia para o Telegram';

    public function handle(
        CotacoesCarteiraServiceInterface $cotacoes,
        TelegramServiceInterface $telegram,
        BannerCotacoesCarteira $banner,
    ): int {
        $opcaoColeta = $this->option('coleta');
        if ($opcaoColeta !== null && !ctype_digit((string) $opcaoColeta)) {
            $this->error('Coleta inválida: use o id numérico da coleta.');
            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');
        $situacao = $cotacoes->situacao((bool) $this->option('forcar'), $opcaoColeta !== null ? (int) $opcaoColeta : null);

        if ($situacao['motivo'] !== 'pendente') {
            if ($situacao['motivo'] === 'abortada' && !$dryRun) {
                Log::warning('carteira:cotacoes-telegram: coleta abortada, não enviada.', ['coleta_id' => $situacao['coleta']->id]);
                $cotacoes->registrarDescarte($situacao['coleta']->id, 'abortada');
            }

            $this->info($situacao['mensagem']);
            return $situacao['motivo'] === 'nao_encontrada' ? self::INVALID : self::SUCCESS;
        }

        if (!$dryRun && !$telegram->configurado()) {
            $this->error('Telegram não configurado: defina TELEGRAM_BOT_TOKEN e TELEGRAM_CHANNEL_ID no .env.');
            return self::FAILURE;
        }

        $coletaId = $situacao['coleta']->id;
        $relatorio = $cotacoes->relatorio($coletaId);
        $legenda = $banner->legenda($relatorio);
        $png = null;

        if (!$this->option('texto')) {
            try {
                $png = $banner->png($relatorio, storage_path('app/telegram'));
                $this->line("Banner: {$png}");
            } catch (Throwable $e) {
                $this->warn($e->getMessage());
                $this->warn('Sem imagem: segue a mensagem em texto.');
                Log::warning('carteira:cotacoes-telegram: banner não gerado, enviando texto.', ['coleta_id' => $coletaId, 'erro' => $e->getMessage()]);
            }
        }

        if ($dryRun) {
            $this->newLine();
            $this->line($png ? $legenda : $banner->texto($relatorio));
            $this->info('Dry-run: nada foi enviado e o marcador não foi gravado.');
            return self::SUCCESS;
        }

        try {
            $png ? $telegram->enviarFoto($png, $legenda) : $telegram->enviarTexto($banner->texto($relatorio));
        } catch (Throwable $e) {
            // A mensagem do TelegramService não traz a URL (que contém o token)
            $cotacoes->registrarEnvio($coletaId, false);
            $this->error($e->getMessage());
            Log::error('carteira:cotacoes-telegram: falha no envio.', ['coleta_id' => $coletaId, 'erro' => $e->getMessage()]);
            return self::FAILURE;
        }

        $cotacoes->registrarEnvio($coletaId, true);
        $this->info("Cotações da coleta #{$coletaId} enviadas" . ($png ? ' (banner).' : ' (texto).'));
        return self::SUCCESS;
    }
}
