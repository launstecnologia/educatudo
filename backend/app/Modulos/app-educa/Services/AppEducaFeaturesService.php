<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\AppEduca\Models\AppEducaConfigModel;

/**
 * Catálogo de funcionalidades do App Educa e regra de disponibilidade:
 *
 *   app ativo (master global) E master autoriza a escola E escola habilita
 *   E feature liberada no master (global + escola) E feature ligada pela escola.
 *
 * "Responsável com permissão" e "aluno com vínculo válido" são validados no tenant pelo
 * ParentStudentAccessPolicy dentro dos controllers WL reutilizados nas rotas /escola/*.
 * Feature ausente do JSON conta como ligada (liberada por padrão dentro de uma escola já habilitada).
 */
class AppEducaFeaturesService
{
    private AppEducaConfigModel $config;

    public function __construct(?AppEducaConfigModel $config = null)
    {
        $this->config = $config ?? new AppEducaConfigModel();
    }

    /** @return array<string, array{label:string,descricao:string}> */
    public static function catalogo(): array
    {
        return [
            'inicio' => ['label' => 'Início', 'descricao' => 'Painel do aluno e resumo.'],
            'boletim' => ['label' => 'Boletim e notas', 'descricao' => 'Notas, boletim e desempenho por matéria.'],
            'provas' => ['label' => 'Provas', 'descricao' => 'Provas e eventos avaliativos.'],
            'exercicios' => ['label' => 'Exercícios', 'descricao' => 'Exercícios e atividades.'],
            'jornadas' => ['label' => 'Jornadas', 'descricao' => 'Jornadas de aprendizagem e redação.'],
            'redacoes' => ['label' => 'Redações', 'descricao' => 'Redações do aluno.'],
            'planos_aula' => ['label' => 'Planos de aula', 'descricao' => 'Planos de aula publicados.'],
            'frequencia' => ['label' => 'Frequência', 'descricao' => 'Faltas e registros de acesso.'],
            'ocorrencias' => ['label' => 'Ocorrências', 'descricao' => 'Ocorrências disciplinares.'],
            'documentos' => ['label' => 'Documentos', 'descricao' => 'Documentos e declarações da família.'],
            'carteirinha' => ['label' => 'Carteirinha', 'descricao' => 'Carteirinha estudantil.'],
            'financeiro' => ['label' => 'Financeiro', 'descricao' => 'Faturas e pagamentos.'],
            'arquivos' => ['label' => 'Arquivos da turma', 'descricao' => 'Materiais e arquivos da turma.'],
            'comunicados' => ['label' => 'Comunicados e calendário', 'descricao' => 'Comunicados, avisos e calendário escolar.'],
            'fale_escola' => ['label' => 'Fale com a escola', 'descricao' => 'Mensagens para a escola.'],
            'educaclub' => ['label' => 'EducaClub', 'descricao' => 'Rede social escolar.'],
            'notificacoes' => ['label' => 'Notificações push', 'descricao' => 'Notificações no aparelho.'],
        ];
    }

    /** @return list<string> */
    public static function chaves(): array
    {
        return array_keys(self::catalogo());
    }

    /**
     * Features liberadas pelo master no nível global (config_global.features_master).
     *
     * @return array<string, bool>
     */
    public function globaisMaster(): array
    {
        $json = $this->config->obterGlobal('features_master', '{}');
        $decodificado = json_decode((string) $json, true);
        return is_array($decodificado) ? $this->normalizarMapa($decodificado) : [];
    }

    /**
     * Features efetivas da escola.
     *
     * @param array<string, mixed>|null $configEscola linha de app_educa_escolas_config
     * @return array<string, bool>
     */
    public function efetivas(?array $configEscola): array
    {
        if ($configEscola === null) {
            return array_fill_keys(self::chaves(), false);
        }
        $globais = $this->globaisMaster();
        $masterEscola = is_array($configEscola['features_master'] ?? null) ? $configEscola['features_master'] : [];
        $escola = is_array($configEscola['features_escola'] ?? null) ? $configEscola['features_escola'] : [];

        $mestreOk = (int) ($configEscola['master_autoriza'] ?? 0) === 1;
        $escolaOk = (int) ($configEscola['escola_habilita'] ?? 0) === 1;

        $saida = [];
        foreach (self::chaves() as $chave) {
            $saida[$chave] = $mestreOk && $escolaOk
                && ($globais[$chave] ?? true)
                && (!array_key_exists($chave, $masterEscola) || (bool) $masterEscola[$chave])
                && (!array_key_exists($chave, $escola) || (bool) $escola[$chave]);
        }
        return $saida;
    }

    /**
     * @param array<string, mixed>|null $configEscola
     */
    public function habilitada(?array $configEscola, string $chave): bool
    {
        $mapa = $this->efetivas($configEscola);
        return $mapa[$chave] ?? false;
    }

    /**
     * Para o painel da escola: o que o master liberou (a escola só liga/desliga dentro disso).
     *
     * @param array<string, mixed> $configEscola
     * @return array<string, bool>
     */
    public function liberadasPeloMaster(array $configEscola): array
    {
        $globais = $this->globaisMaster();
        $masterEscola = is_array($configEscola['features_master'] ?? null) ? $configEscola['features_master'] : [];
        $saida = [];
        foreach (self::chaves() as $chave) {
            $saida[$chave] = ($globais[$chave] ?? true)
                && (!array_key_exists($chave, $masterEscola) || (bool) $masterEscola[$chave]);
        }
        return $saida;
    }

    /**
     * Converte entrada de formulário/JSON (checkboxes) em mapa só com chaves do catálogo.
     *
     * @param array<string, mixed> $entrada chave => valor ('1','on',true...) — ausente = desligada
     * @return array<string, bool>
     */
    public function mapaDeFormulario(array $entrada): array
    {
        $saida = [];
        foreach (self::chaves() as $chave) {
            $valor = $entrada[$chave] ?? null;
            $saida[$chave] = $valor === true || $valor === 1 || $valor === '1' || $valor === 'on' || $valor === 'true';
        }
        return $saida;
    }

    /**
     * @param array<string, mixed> $mapa
     * @return array<string, bool>
     */
    private function normalizarMapa(array $mapa): array
    {
        $saida = [];
        foreach (self::chaves() as $chave) {
            if (array_key_exists($chave, $mapa)) {
                $saida[$chave] = (bool) $mapa[$chave];
            }
        }
        return $saida;
    }
}
