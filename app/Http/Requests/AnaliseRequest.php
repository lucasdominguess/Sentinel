<?php

namespace App\Http\Requests;

use App\Services\AnaliseCarteiraService;
use Illuminate\Foundation\Http\FormRequest;

// Análise da carteira: período (dia/semana/mês) e data de referência (padrão: hoje na B3)
class AnaliseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'periodo' => ['nullable', 'in:' . implode(',', array_keys(AnaliseCarteiraService::PERIODOS))],
            'data' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:' . AnaliseCarteiraService::hoje()],
        ];
    }

    public function messages(): array
    {
        return [
            'periodo.in' => 'Período inválido.',
            'data.date_format' => 'Data inválida.',
            'data.before_or_equal' => 'A data não pode ser futura.',
        ];
    }

    /** @return array{periodo: string, data: ?string} */
    public function filtro(): array
    {
        $dados = $this->validated();

        return ['periodo' => $dados['periodo'] ?? 'dia', 'data' => $dados['data'] ?? null];
    }
}
