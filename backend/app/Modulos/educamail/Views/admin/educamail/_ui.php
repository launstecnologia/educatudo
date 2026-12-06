<?php
// Helpers de apresentação do EducaMail (badges pill, datas e classes de formulário).
if (!function_exists('educamail_e')) {
    function educamail_e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }

    function educamail_badge(string $variante, string $rotulo): string
    {
        $cores = [
            'ativo' => 'bg-green-100 text-green-800',
            'erro' => 'bg-red-100 text-red-800',
            'pendente' => 'bg-amber-100 text-amber-800',
            'info' => 'bg-blue-100 text-blue-800',
            'neutro' => 'bg-slate-100 text-slate-700',
        ];
        return '<span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full ' . ($cores[$variante] ?? $cores['neutro']) . '">' . educamail_e($rotulo) . '</span>';
    }

    function educamail_badge_mensagem(string $estado): string
    {
        $variante = match ($estado) {
            'accepted', 'relayed' => 'ativo',
            'queued', 'processing', 'deferred' => 'pendente',
            'unknown' => 'info',
            'bounced', 'complained', 'failed' => 'erro',
            default => 'neutro',
        };
        return educamail_badge($variante, \App\Modulos\EducaMail\Suporte\Catalogo::ESTADOS_MENSAGEM[$estado] ?? $estado);
    }

    function educamail_badge_config(string $estado): string
    {
        $variante = match ($estado) {
            'ativo' => 'ativo',
            'pronto_teste' => 'info',
            'pendente_dns', 'verificando' => 'pendente',
            'erro', 'suspenso' => 'erro',
            default => 'neutro',
        };
        return educamail_badge($variante, \App\Modulos\EducaMail\Suporte\Catalogo::ESTADOS_CONFIG[$estado] ?? $estado);
    }

    function educamail_badge_campanha(string $estado): string
    {
        $variante = match ($estado) {
            'concluida' => 'ativo',
            'enviando', 'agendada', 'aprovada' => 'info',
            'rascunho', 'aguardando_aprovacao', 'pausada' => 'pendente',
            'cancelada' => 'erro',
            default => 'neutro',
        };
        return educamail_badge($variante, \App\Modulos\EducaMail\Suporte\Catalogo::ESTADOS_CAMPANHA[$estado] ?? $estado);
    }

    function educamail_data(?string $data): string
    {
        if (!$data) {
            return '—';
        }
        $ts = strtotime($data);
        return $ts ? date('d/m/Y H:i', $ts) : '—';
    }
}

$emCampo = 'w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';
$emLabel = 'block text-sm font-medium text-gray-700 mb-2';
$emBotao = 'inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm';
$emBotaoSecundario = 'inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors';
$emBotaoPerigo = 'inline-flex items-center px-4 py-2.5 border border-red-200 rounded-lg text-sm font-medium text-red-700 bg-white hover:bg-red-50 transition-colors';
$emToken = '<input type="hidden" name="_token" value="' . educamail_e($csrf_token ?? '') . '">';
