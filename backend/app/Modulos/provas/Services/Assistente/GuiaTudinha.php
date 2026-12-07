<?php

namespace App\Modulos\Provas\Services\Assistente;

/** Ajuda de navegação sem consultar dados pessoais nem gravar operações. */
final class GuiaTudinha
{
    // A primeira expressão específica vence. Os destinos são itens do menu administrativo.
    private const GUIAS = [
        ['nota.*(extern|outra escola|anterior|origem)|nota.*transferid|transferid.*nota|meio do ano', 'students', 'Notas da escola anterior', 'Abra o aluno e entre em Vida Escolar > Trajetória > Chegou no meio do ano. Confira a escola de origem e a data de ingresso. Preencha as notas por período e matéria, escolha Salvar notas no boletim e confirme. Confira os períodos em Vida Escolar > Boletim.'],
        ['(layout|modelo|personaliz|formato|logotipo|logo ).*(document|boletim|historico|ficha)|layout de documento', 'modelos-documentos', 'Layout de documentos', 'Escolha o tipo de documento e abra o modelo usado pela escola. Revise os campos dinâmicos e a prévia com um aluno da turma antes de salvar. Para mudar médias, use a regra de notas.'],
        ['(configur|montar|criar|clonar|duplicar|estrutura|formula).*boletim|boletim.*(configur|clon|formula)', 'eventos-avaliativos/boletim', 'Configurar o boletim', 'Escolha a regra, o ano e a turma. Confira as colunas de cada período, os eventos vinculados e as fórmulas. Se usar Clonar bimestre, revise o destino e as referências antes de concluir e aplicar. Para mudar só o visual, use Layout de documentos.'],
        ['ata (final|do conselho|de conselho)|emitir ata', 'fechamento', 'Ata final', 'Selecione o ano letivo e a turma. Confira os resultados homologados e abra a ata do conselho nas ações da turma. Compare uma linha aprovada e uma reprovada antes de imprimir.'],
        ['historico escolar|emitir historico|ficha individual|segunda via.*boletim', 'students', 'Documentos do aluno', 'Localize o aluno e abra Vida Escolar > Histórico / emissões. Escolha o documento e confira o modelo antes de emitir. Para uma segunda via, procure a emissão anterior e use Abrir.'],
        ['(reabr.*(ano|periodo|bimestre|turma|fechamento|homolog)|retific.*(nota|resultado|fechamento|homolog)|desfaz.*homolog|alterar.*homolog|corrigir.*homolog)', 'fechamento', 'Retificar resultados', 'Localize o período e a turma homologada. Confira o alcance da retificação e informe o motivo antes de confirmar. Depois de revisar os lançamentos, confira os resultados e homologue novamente. A operação exige permissão.'],
        ['(bloquear|exigir|obrigatori).*frequencia|regras de homologacao', 'resultados-finais/layouts', 'Regras de homologação', 'Confira a opção Frequência calculada e chamadas vencidas concluídas. Quando exigida, resolva as chamadas vencidas e confira o percentual antes de homologar. A regra vale para a escola.'],
        ['homolog.*(recupera|trimestre|bimestre)|recupera.*homolog|(gente|aluno).*recupera', 'fechamento', 'Homologar com recuperação em aberto', 'No trimestre ou bimestre, quem ainda não fez a recuperação continua como Recuperação e não entra na homologação. Quem ficou abaixo depois da recuperação fica como Recuperação concluída e pode ser homologado. Reprovado por rendimento só vale no fechamento do ano. Confira a nota daquele período, não a média anual.'],
        ['homolog|fechamento|fechar (o |a )?(ano|turma|bimestre|periodo|notas)', 'fechamento', 'Fechamento', 'Selecione o ano, o período e a turma. Em Alunos, confira as disciplinas, recuperações e pendências de frequência. Use Iniciar fechamento apenas após revisar o grupo. Para um aluno, abra as ações individuais.'],
        ['recuperacao|exame final|convoca', 'eventos-avaliativos', 'Recuperação', 'Abra a regra e escolha a recuperação no Chaveamento. Em Ações > Editar, confira a média por disciplina. Use Puxar alunos abaixo da média, revise a seleção e salve. Para lançar a nota, abra Detalhes e escolha a linha do professor.'],
        ['clon.*bimestre|duplic.*bimestre', 'eventos-avaliativos', 'Clonar bimestre', 'No Chaveamento, escolha o bimestre de origem e use Clonar bimestre. Confira o destino, as datas e os professores. Se a intenção for copiar as colunas do boletim, abra a configuração do boletim.'],
        ['(lanc|registr|digit|inser|coloc|salv|alter|corrig|dar|editar|preench|log|audit).*nota|lancamento de notas|notas.*(log|audit)', 'eventos-avaliativos', 'Lançamento de notas', 'Abra a regra e selecione o bimestre no Chaveamento. No evento, vá a Ações > Detalhes. Na linha do professor e da disciplina, clique em Lançar notas. Confira a turma, salve e consulte o Log da grade para revisar alterações.'],
        ['evento avaliativo|eventos avaliativos|chaveamento|prova mensal|prova bimestral', 'eventos-avaliativos', 'Eventos Avaliativos', 'Abra a regra de notas e escolha o período no Chaveamento. Use Novo evento para cadastrar uma avaliação. Confira tipo, data, turmas, disciplinas e professores. Para consultar um evento existente, use Ações > Detalhes.'],
        ['boletim|vida escolar', 'students', 'Boletim do aluno', 'Busque o aluno e abra Vida Escolar > Boletim. Selecione o ano e confira as disciplinas. Para atualizar a leitura, use Sincronizar eventos. Para imprimir, escolha Baixar boletim (PDF).'],
        ['demonstrativo de notas', 'boletins', 'Demonstrativo de notas', 'Selecione a regra e confira as colunas e médias do período. Para a apresentação impressa, consulte Layout de documentos.'],
        ['regras? de aprovacao|criterios? de aprovacao|media minima|frequencia minima|regras? de notas|regras? academicas', 'regras-academicas', 'Regras de Aprovação', 'Localize a regra do ano e da etapa. Confira os limites de média e frequência e o tratamento da recuperação antes de alterar os critérios.'],
        ['sala de aula|salas|ambiente fisico|cadastrar sala', 'salas', 'Salas e ambientes', 'Procure o ambiente na relação de salas e confira a identificação antes de associá-lo a uma turma.'],
        ['comunicacao escolar|comunicado|mensagem.*familia', 'comunicacao-escolar', 'Comunicação Escolar', 'Confira os destinatários do comunicado e revise o conteúdo antes do envio.'],
        ['aviso.*familia', 'calendario-escolar', 'Avisos à família', 'Escolha a data do aviso e confira quais famílias devem recebê-lo antes de publicar.'],
        ['reuniao|reunioes', 'reunioes/geral', 'Reuniões', 'Consulte a agenda e confira data, horário e participantes antes de marcar a reunião.'],
        ['arquivos?|anexar arquivo', 'arquivos', 'Arquivos', 'Procure pelo nome do arquivo e confirme que é a versão desejada antes de compartilhar.'],
        ['apostila|meu material', 'apostilas-ia', 'Meu Material', 'Confira os materiais existentes e selecione o conteúdo que deseja preparar para a turma.'],
        ['educainclui|inclusao', 'inclusao', 'EducaInclui', 'Abra o acompanhamento de inclusão e localize o estudante. Compartilhe informações individuais apenas com a equipe autorizada.'],
        ['plano.*educacion|plano financeiro', 'finance/plans', 'Planos educacionais', 'Confira o plano do período, os valores e as condições antes de associá-lo ao contrato.'],
        ['desconto|bolsa de estudo', 'finance/discount-rules', 'Descontos', 'Confira a regra de desconto, a validade e os critérios de aplicação antes de associá-la à cobrança.'],
        ['contrato', 'finance/contracts', 'Contratos', 'Localize o contrato e confira o responsável, a vigência e o plano vinculado antes de emitir uma via.'],
        ['inadimpl|pagamento.*atras', 'finance/report/inadimplencia', 'Inadimplência', 'Selecione o período de vencimento e confira os títulos em aberto antes de contatar o responsável.'],
        ['conta.*pagar|despesa', 'finance/bills', 'Contas a pagar', 'Confira o fornecedor, o vencimento e o valor do título antes de registrar o pagamento.'],
        ['cobranca|boleto|mensalidade', 'finance/charges', 'Cobrança', 'Localize a cobrança pelo responsável e período. Confira o vencimento, o valor e a situação antes de emitir outra via.'],
        ['alertas? sensiveis', 'monitoramento/alertas', 'Alertas sensíveis', 'Consulte os alertas do período e revise o contexto do registro com a equipe autorizada.'],
        ['monitoramento escolar', 'monitoramento-escolar', 'Monitoramento escolar', 'Abra o painel e confira o período e o grupo de alunos do indicador.'],
        ['tentativas de login', 'tentativas-login', 'Tentativas de login', 'Confira a data e o resultado das tentativas da conta em questão.'],
        ['aulas? online', 'aulas-online', 'Aulas Online', 'Confira a turma, o horário e o acesso à aula agendada.'],
        ['ead|ambiente virtual|ava\\b', 'ava', 'Ambiente virtual', 'Abra o curso e confira os conteúdos e atividades disponíveis para a turma.'],
        ['bncc|plano de curso', 'bncc', 'Plano de curso', 'Confira a etapa e o componente curricular antes de selecionar as habilidades da BNCC.'],
        ['minicurso|educacursos', 'minicursos', 'EducaCursos', 'Localize o curso e confira os conteúdos e o público previsto antes de disponibilizá-lo.'],
        ['jornada.*redacao|redacao', 'redacao-professor', 'Jornada da Redação', 'Selecione a proposta de redação para acompanhar as entregas e avaliações.'],
        ['jornada', 'jornadas', 'Jornada do Aluno', 'Confira a jornada e a turma vinculada antes de acompanhar as atividades dos alunos.'],
        ['almoxarifado|estoque', 'almoxarifado', 'Almoxarifado', 'Pesquise o material e confira o saldo e a unidade antes de registrar uma movimentação.'],
        ['patrimonio|bem patrimonial', 'patrimonio', 'Patrimônio', 'Localize o bem pelo nome ou identificação e confira onde ele está alocado.'],
        ['rotina escolar', 'rotina', 'Rotina', 'Confira a turma e a data antes de acompanhar os registros da rotina.'],
        ['censo escolar', 'censo', 'Censo Escolar', 'Selecione o ano de referência e confira os dados de alunos, turmas e profissionais.'],
        ['esteira', 'matricula/esteira', 'Esteira de matrícula', 'Localize a solicitação e confira a etapa e os dados pendentes antes de avançar.'],
        ['virada de ano|virar o ano', 'enrollment/virada', 'Virada de ano', 'Confira os anos de origem e destino e revise os resultados do fechamento antes de avançar.'],
        ['relatorio completo', 'relatorios/completo', 'Relatório completo', 'Escolha o período e os grupos que deseja incluir e confira os filtros do relatório.'],
        ['avatar', 'avatares-alunos', 'Avatares dos alunos', 'Localize o aluno e confira a imagem associada ao cadastro.'],
        ['ticket', 'dev/tickets', 'Tickets', 'Confira se já existe um chamado sobre o assunto antes de abrir outro. Descreva a tela e os passos realizados.'],
        ['administrador|usuario admin', 'usuarios', 'Administradores', 'Procure a conta existente e confira o perfil associado. Para definir acessos por módulo, consulte Perfis de Permissão.'],
        ['monitores|cadastrar monitor', 'monitors', 'Monitores', 'Localize o monitor e confira os vínculos do cadastro.'],
        ['documentos? institucionais', 'documentos-institucionais', 'Documentos institucionais', 'Procure o documento da escola e confira sua versão antes de disponibilizá-lo.'],
        ['pacotes? de tudicoins', 'creditos/pacotes', 'Pacotes de TudiCoins', 'Compare as quantidades e condições dos pacotes disponíveis antes de escolher.'],
        ['tudicoins|creditos da escola', 'tudicoins', 'TudiCoins da escola', 'Abra a carteira da instituição e confira o saldo e as movimentações.'],
        ['dados da escola|instituicao|unidade escolar', 'unidades', 'Instituição', 'Localize a unidade escolar e confira os dados de identificação usados nos documentos.'],
        ['layout do sistema|aparencia do sistema', 'dev/aparencia', 'Layout do Sistema', 'Confira a identidade visual do painel. Para alterar um PDF, use Layout de documentos.'],
        ['matriz curricular|matrizes curriculares', 'matrizes-curriculares', 'Matriz curricular', 'Localize o curso e a série. Abra a matriz do ano correspondente e confira os componentes e as cargas horárias antes de vinculá-la à turma.'],
        ['plano.*aula', 'planos-aula', 'Planos de aula', 'Escolha turma e disciplina. Confira o período, os objetivos e o conteúdo do plano.'],
        ['ocorrencia', 'ocorrencias', 'Ocorrências', 'Localize o aluno, confira a turma e a data. Ao registrar uma ocorrência, descreva os fatos e revise os destinatários antes de confirmar.'],
        ['remanej|mudar.*turma|trocar.*turma|transferir.*turma', 'students/remanejamento', 'Remanejamento', 'Confira o aluno, a turma de origem e a de destino. Revise a data de movimentação e a matrícula antes de confirmar.'],
        ['carteirinha|carteira estudantil', 'carteirinha', 'Carteirinha', 'Localize o aluno ou a turma e confira foto e identificação antes de emitir.'],
        ['perfil de permiss|permissoes|permissao', 'permissoes-perfis', 'Perfis de permissão', 'Localize o perfil e confira as ações permitidas por módulo. Alterações podem afetar todos os usuários daquele perfil.'],
        ['componente curricular|componentes curriculares|disciplina|materias?\b', 'componentes-curriculares', 'Componentes curriculares', 'Pesquise a disciplina antes de cadastrar outra. Confira o nome e a sigla e depois verifique sua inclusão na matriz curricular da série.'],
        ['ano letivo|ano escolar', 'ano-letivo', 'Ano letivo', 'Confira se o ano já existe. No cadastro do ano, revise as datas de início e fim e os períodos letivos antes de configurar as turmas.'],
        ['calendario letivo', 'calendario-letivo', 'Calendário letivo', 'Selecione o ano e confira os dias letivos, recessos e feriados antes de organizar as aulas.'],
        ['calendario|feriado', 'calendario-escolar', 'Calendário escolar', 'Navegue até o mês desejado e confira os eventos da escola na data escolhida.'],
        ['grade horaria|horario de aula|horarios das aulas', 'grade-horaria', 'Grade horária', 'Escolha a turma e o turno. Confira os horários por dia da semana, disciplina e professor.'],
        ['chamada.*diario|diario.*chamada', 'diario', 'Chamada no diário', 'Abra o diário da turma e selecione a aula e a disciplina. Confira a lista de alunos na data da aula antes de registrar as presenças e faltas.'],
        ['frequencia|faltas?\b|presenca|chamada', 'frequencia', 'Frequência', 'Selecione o período e o evento da turma. Em Lançar faltas, confirme a data e a lista de alunos antes de salvar. Para registrar a aula, consulte também o Diário.'],
        ['diario|conteudo da aula', 'diario', 'Diário', 'Abra a turma e a disciplina. Confira a data da aula e o conteúdo lançado antes de concluir o registro.'],
        ['conselho de classe', 'conselhos', 'Conselho de classe', 'Selecione a turma e o período. Confira os resultados por aluno e registre as decisões antes do fechamento.'],
        ['rematricula', 'enrollment/rematricula-lote', 'Rematrícula em lote', 'Confira o ano de origem, o destino e os alunos selecionados. Revise a lista antes de confirmar a rematrícula em lote.'],
        ['matricul', 'enrollment', 'Matrícula', 'Pesquise primeiro o cadastro do aluno. Confira ano letivo, curso, série, turma e data de ingresso antes de concluir a matrícula.'],
        ['prova online|provas online|criar prova', 'provas', 'Provas', 'Confira as provas existentes. Ao criar uma prova, revise questões, turma e período de aplicação antes de disponibilizá-la.'],
        ['professor|docente', 'teachers', 'Professores', 'Pesquise o professor antes de criar um cadastro. Confira os dados e os vínculos com turmas e disciplinas.'],
        ['alun|estudante|responsave', 'students', 'Alunos', 'Pesquise pelo nome ou RA. Abra a ficha para consultar dados e responsáveis. Para um novo aluno, confira se já existe cadastro e depois registre a matrícula.'],
        ['turma', 'turmas', 'Turmas', 'Confira ano letivo, curso, série e turno. Ao cadastrar a turma, confira a matriz curricular e os professores vinculados.'],
        ['curso|serie', 'cursos-series', 'Cursos e séries', 'Localize o curso e confira quais séries estão vinculadas a ele antes de cadastrar a turma.'],
        ['biblioteca|livro', 'biblioteca', 'Biblioteca', 'Pesquise o título no acervo e confira a disponibilidade do exemplar antes de registrar um empréstimo.'],
        ['financeiro', 'financeiro-escolar', 'Financeiro escolar', 'Confira o período e localize o responsável ou aluno. Revise o vencimento e a situação da cobrança.'],
        ['mural|recado', 'mural-recados', 'Mural de recados', 'Confira o público e o conteúdo do recado antes da publicação.'],
        ['relatorio', 'relatorios', 'Relatórios', 'Escolha o relatório desejado e revise os filtros de ano, período e turma antes de gerar.'],
        ['assinatura digital', 'configuracao/assinatura-digital', 'Assinatura digital', 'Confira a configuração de assinatura da instituição e os responsáveis pelos documentos antes da emissão.'],
        ['documento', 'modelos-documentos', 'Layout de documentos', 'Selecione o tipo e o modelo para conferir a prévia. Para emitir o documento de um aluno, abra Alunos > Vida Escolar > Histórico / emissões.'],
    ];

    public static function responder(string $texto, array $historico = []): ?string
    {
        $q = strtr(mb_strtolower($texto), ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','õ'=>'o','ô'=>'o','ú'=>'u','ç'=>'c']);
        $q = trim(preg_replace('/[^a-z0-9]+/', ' ', $q));
        if (preg_match('/^(e )?(onde clico|qual o link|me manda o link|como abro|onde fica|qual o caminho)$/', $q)) {
            foreach (array_reverse($historico) as $turno) {
                if (($turno['role'] ?? '') === 'assistant') {
                    $anterior = (string) ($turno['content'] ?? '');
                    foreach (self::GUIAS as $guia) {
                        if ($anterior === self::formatar($guia)) {
                            return $anterior;
                        }
                    }
                    break;
                }
            }
        }
        if (preg_match('/^(oi |ola |tudinha |por favor )*(ajuda|como usar a tudinha|o que voce faz|como usar o sistema)$/', $q)) {
            return "Posso orientar você pelo painel. Experimente perguntar **Como lançar notas?**, **Onde emito um histórico escolar?** ou **Como fechar a turma?**";
        }
        if (preg_match('/\b(segunda chamada|reabrir chamado|como saber se|como ta|como se saiu|como tirar nota|como melhorar|como calcular|como e calculad[ao]s?)\b/', $q)) {
            return null;
        }
        if (!preg_match('/\b(como|onde|aonde|me manda o link|abrir a tela|em qual tela|cad[e]|qual (o )?(caminho|menu|link|tela)|passo a passo|me ensina|me orienta|ajuda|link (para|de|do|da)|nao (acho|encontro|consigo|sei)|preciso (de |aprender )?(cadastrar|lancar|emitir|configurar)|quero (saber|aprender))\b/', $q)
            || preg_match('/\b(como (esta|estao|foi|ficou|vai|anda|se saiu|terminou|fechou|andam|ficaram|foram)|quero saber (se|qual|quais|quanto)|quantos|quantas|quanto|quais|percentual|desempenho|ranking|quem|qual (e )?a (nota|media))\b/', $q)) {
            return null;
        }
        foreach (self::GUIAS as $guia) {
            if (preg_match('~\\b(?:' . $guia[0] . ')~', $q)) {
                return self::formatar($guia);
            }
        }
        return null;
    }

    private static function formatar(array $guia): string
    {
        return '**' . $guia[2] . "**\n" . $guia[3] . "\n\n[ Abrir " . $guia[2] . ' ](/admin/' . $guia[1] . ')';
    }
}
