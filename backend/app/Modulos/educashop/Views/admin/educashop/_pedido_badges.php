<?php
/**
 * Badges de status do pedido EducaShop.
 *
 * @param string $status
 * @param 'financeiro'|'atendimento' $tipo
 */
if (!function_exists('educashopBadgePedido')) {
    function educashopBadgePedido(string $status, string $tipo = 'financeiro'): string
    {
        $status = trim($status);
        if ($tipo === 'atendimento') {
            $map = [
                'nao_iniciado' => ['Não iniciado', 'bg-slate-100 text-slate-700'],
                'separacao' => ['Separação', 'bg-sky-100 text-sky-800'],
                'retirada' => ['Retirada', 'bg-violet-100 text-violet-800'],
                'entregue' => ['Entregue', 'bg-emerald-100 text-emerald-800'],
                'cancelado' => ['Cancelado', 'bg-red-100 text-red-800'],
            ];
        } else {
            $map = [
                'pendente' => ['Pendente', 'bg-amber-100 text-amber-800'],
                'pago' => ['Pago', 'bg-emerald-100 text-emerald-800'],
                'vencido' => ['Vencido', 'bg-orange-100 text-orange-800'],
                'cancelado' => ['Cancelado', 'bg-red-100 text-red-800'],
            ];
        }
        $item = $map[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'bg-gray-100 text-gray-700'];
        return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ' . $item[1] . '">'
            . htmlspecialchars($item[0], ENT_QUOTES, 'UTF-8')
            . '</span>';
    }
}
