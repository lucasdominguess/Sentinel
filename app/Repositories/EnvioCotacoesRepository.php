<?php

namespace App\Repositories;

use App\Contracts\Repositories\EnvioCotacoesRepositoryInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

// Marcador da última coleta tratada pela rotina carteira:cotacoes-telegram
// ({coleta_id, tentativas, enviado_em}). Fica em arquivo no disco `local`, e não no
// cache, porque o deploy roda optimize:clear e apagaria o estado (reenvio da coleta).
class EnvioCotacoesRepository implements EnvioCotacoesRepositoryInterface
{
    private const ARQUIVO = 'telegram/cotacoes-carteira.json';

    public function ultimo(): ?array
    {
        $disco = Storage::disk('local');
        if (!$disco->exists(self::ARQUIVO)) {
            return null;
        }

        $estado = json_decode((string) $disco->get(self::ARQUIVO), true);

        return is_array($estado) ? $estado : null;
    }

    // Grava num temporário e renomeia: uma execução interrompida não deixa JSON pela metade
    public function salvar(array $estado): void
    {
        $disco = Storage::disk('local');
        $temporario = self::ARQUIVO . '.tmp';

        $gravou = $disco->put($temporario, json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if (!$gravou || !$disco->move($temporario, self::ARQUIVO)) {
            throw new RuntimeException('Não foi possível gravar o marcador ' . self::ARQUIVO . ' no disco local.');
        }
    }
}
