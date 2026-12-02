<?php

namespace Tests\Support;

// Variáveis do Telegram controladas pelo teste, sem depender do .env da máquina: cada uma da lista
// é definida (ou apagada) em $_ENV, $_SERVER e no ambiente do processo, onde o env() do Laravel
// procura. restaurarAmbienteTelegram() devolve o estado de antes do teste.
trait AmbienteTelegram
{
    private const VARIAVEIS_TELEGRAM = [
        'TELEGRAM_BOT_TOKEN',
        'TELEGRAM_API_KEY',
        'TELEGRAM_CHANNEL_ID',
        'TELEGRAM_CHAT_ID',
        'TELEGRAM_COTACOES_CARTEIRA_ENABLED',
        'TELEGRAM_COTACOES_CARTEIRA',
    ];

    private array $ambienteAnterior = [];

    protected function prepararAmbienteTelegram(): void
    {
        foreach (self::VARIAVEIS_TELEGRAM as $nome) {
            $processo = getenv($nome);

            $this->ambienteAnterior[$nome] = [
                $_ENV[$nome] ?? null,
                $_SERVER[$nome] ?? null,
                $processo === false ? null : $processo,
            ];
        }
    }

    protected function restaurarAmbienteTelegram(): void
    {
        foreach ($this->ambienteAnterior as $nome => [$env, $server, $processo]) {
            $this->gravarVariavel($nome, $env, $server, $processo);
        }

        $this->ambienteAnterior = [];
    }

    // Define só as variáveis dadas; as demais da lista ficam apagadas
    protected function ambiente(array $valores): void
    {
        foreach (self::VARIAVEIS_TELEGRAM as $nome) {
            $valor = isset($valores[$nome]) ? (string) $valores[$nome] : null;

            $this->gravarVariavel($nome, $valor, $valor, $valor);
        }
    }

    // Reavalia config/services.php com o ambiente atual e aplica o bloco telegram no app
    protected function aplicarTelegramDoAmbiente(): void
    {
        $servicos = require config_path('services.php');

        config(['services.telegram' => $servicos['telegram']]);
    }

    // Canal de log 'telegram' reavaliado com o ambiente atual (apiKey e channel)
    protected function logTelegramDoAmbiente(): array
    {
        $logging = require config_path('logging.php');

        return $logging['channels']['telegram']['with'];
    }

    private function gravarVariavel(string $nome, ?string $env, ?string $server, ?string $processo): void
    {
        if ($env === null) {
            unset($_ENV[$nome]);
        } else {
            $_ENV[$nome] = $env;
        }

        if ($server === null) {
            unset($_SERVER[$nome]);
        } else {
            $_SERVER[$nome] = $server;
        }

        if ($processo === null) {
            putenv($nome);
        } else {
            putenv("{$nome}={$processo}");
        }
    }
}
