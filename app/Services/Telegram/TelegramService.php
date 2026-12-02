<?php

namespace App\Services\Telegram;

use App\Contracts\Services\TelegramServiceInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Envio pela Bot API do Telegram, direto por HTTP (sem lib). Mensagens em parse_mode HTML:
 * quem monta o texto escapa os valores (só <b>, <i> e afins são interpretados).
 *
 * O token vai na URL da Bot API, então erros de rede são relançados sem a URL — a exceção
 * original do Guzzle a inclui e acabaria no log.
 */
class TelegramService implements TelegramServiceInterface
{
    // Limites da Bot API
    private const LEGENDA_MAX = 1024;
    private const TEXTO_MAX = 4096;

    public function configurado(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.chat_id'));
    }

    public function enviarFoto(string $caminho, string $legenda = ''): void
    {
        if (!is_file($caminho)) {
            throw new RuntimeException("Imagem não encontrada: {$caminho}");
        }

        $this->chamar('sendPhoto', fn (PendingRequest $http) => $http
            ->attach('photo', file_get_contents($caminho), basename($caminho)), [
                'caption' => Str::limit($legenda, self::LEGENDA_MAX - 3),
                'parse_mode' => 'HTML',
            ]);
    }

    public function enviarTexto(string $texto): void
    {
        $this->chamar('sendMessage', null, [
            'text' => Str::limit($texto, self::TEXTO_MAX - 3),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ]);
    }

    private function chamar(string $metodo, ?callable $preparar, array $campos): Response
    {
        if (!$this->configurado()) {
            throw new RuntimeException('Telegram não configurado: defina TELEGRAM_BOT_TOKEN e TELEGRAM_CHANNEL_ID no .env.');
        }

        $http = Http::timeout(30)->retry(2, 2000, throw: false);
        if ($preparar) {
            $http = $preparar($http);
        } else {
            $http = $http->asForm();
        }

        try {
            $resposta = $http->post(
                'https://api.telegram.org/bot' . config('services.telegram.token') . '/' . $metodo,
                ['chat_id' => config('services.telegram.chat_id')] + $campos,
            );
        } catch (ConnectionException) {
            throw new RuntimeException("Telegram ({$metodo}): falha de conexão com api.telegram.org.");
        }

        if (!$resposta->successful() || !$resposta->json('ok')) {
            $descricao = $resposta->json('description') ?? "HTTP {$resposta->status()}";
            throw new RuntimeException("Telegram ({$metodo}) recusou o envio: {$descricao}");
        }

        return $resposta;
    }
}
