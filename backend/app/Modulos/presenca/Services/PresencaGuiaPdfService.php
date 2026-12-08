<?php

namespace App\Modulos\Presenca\Services;

/**
 * PDF do contrato da catraca para enviar à InfoKings. O token não entra no arquivo.
 */
class PresencaGuiaPdfService
{
    public function gerar(string $baseUrl): string
    {
        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($this->html($baseUrl), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $this->rodape($dompdf);
        return (string) $dompdf->output();
    }

    private function rodape(\Dompdf\Dompdf $dompdf): void
    {
        $canvas = $dompdf->getCanvas();
        $fonte = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $cinza = [0.42, 0.45, 0.50];
        $canvas->page_line(46, 800, 549, 800, [0.90, 0.91, 0.92], 0.6);
        $canvas->page_text(46, 812, 'EducaTudo   ·   Integração da catraca   ·   InfoKings', $fonte, 8, $cinza);
        $canvas->page_text(468, 812, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fonte, 8, $cinza);
    }

    private function logoDataUri(): string
    {
        $pasta = dirname(__DIR__, 4) . '/public/assets/logos';
        $raiz = realpath($pasta);
        $real = realpath($pasta . '/logo-educatudo-black.png');
        if ($raiz === false || $real === false || !str_starts_with($real, $raiz . DIRECTORY_SEPARATOR)) {
            return '';
        }
        if (!is_file($real) || !is_readable($real)) {
            return '';
        }
        $bin = file_get_contents($real);
        if (!is_string($bin) || $bin === '' || strlen($bin) > 1024 * 1024) {
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($bin);
    }

    private function urlQuebravel(string $url): string
    {
        $partes = explode('/', $url);
        if (count($partes) < 3) {
            return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        }
        $host = str_replace('-', '&#8209;', htmlspecialchars($partes[0] . '//' . $partes[2], ENT_QUOTES, 'UTF-8'));
        $caminho = '';
        foreach (array_slice($partes, 3) as $pedaco) {
            $caminho .= '/' . "\u{200B}" . htmlspecialchars($pedaco, ENT_QUOTES, 'UTF-8');
        }
        return $host . $caminho;
    }

    private function html(string $baseUrl): string
    {
        $base = rtrim($baseUrl, '/');
        if ($base === '') {
            $base = 'https://escola.educatudo.com.br';
        }
        $e = static function (string $valor): string {
            return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
        };
        $url = function (string $caminho) use ($base): string {
            return $this->urlQuebravel($base . $caminho);
        };
        $passagens = $url('/api/webhooks/presenca/infokings');
        $alunos = $url('/api/webhooks/presenca/infokings/alunos');
        $turmas = $url('/api/webhooks/presenca/infokings/turmas');
        $responsaveis = $url('/api/webhooks/presenca/infokings/responsaveis');
        $generico = $url('/api/webhooks/presenca');
        $hoje = $e(date('d/m/Y'));
        $logo = $this->logoDataUri();
        $marca = $logo !== ''
            ? '<img src="' . $logo . '" alt="EducaTudo" width="168" height="27">'
            : '<strong class="marca-texto">EducaTudo</strong>';

        return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 16mm 15mm 20mm 15mm; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1c1917; line-height: 1.45; margin: 0; }
  p { margin: 0 0 8px; }
  h2 { font-size: 13px; color: #111111; margin: 16px 0 8px; padding: 0 0 4px; border-bottom: 1.5px solid #111111; page-break-after: avoid; }
  h3 { font-size: 11px; color: #111111; margin: 12px 0 4px; page-break-after: avoid; }
  ol { margin: 0 0 8px; padding-left: 18px; }
  li { margin-bottom: 4px; }
  table { width: 100%; border-collapse: collapse; margin: 0 0 10px; }
  th, td { text-align: left; vertical-align: top; }
  .dados th, .dados td { border-bottom: 1px solid #e7e5e4; padding: 5px 6px; }
  .dados { page-break-inside: avoid; }
  .dados th { font-size: 8px; letter-spacing: 0.04em; text-transform: uppercase; color: #78716c; background: #fafaf9; border-bottom: 1px solid #d6d3d1; }
  .dados td.num { font-family: DejaVu Sans Mono, monospace; font-size: 9px; white-space: nowrap; }
  code, pre { font-family: DejaVu Sans Mono, monospace; }
  code { font-size: 9px; }
  pre { font-size: 8.5px; background: #fafaf9; border: 1px solid #e7e5e4; border-left: 3px solid #111111; padding: 8px 10px; white-space: pre-wrap; margin: 0 0 8px; page-break-inside: avoid; }
  .marca img { display: block; }
  .marca-texto { font-size: 16px; letter-spacing: -0.02em; }
  .topo td { vertical-align: middle; padding: 0; border: 0; }
  .kicker { font-size: 8px; letter-spacing: 0.14em; text-transform: uppercase; color: #a8a29e; text-align: right; }
  .titulo { font-size: 20px; line-height: 1.15; color: #111111; margin: 10px 0 2px; }
  .subtitulo { font-size: 11px; color: #44403c; margin: 0 0 8px; }
  .traco { height: 3px; background: #111111; margin: 0 0 8px; }
  .traco span { display: inline-block; width: 42px; height: 3px; background: #f97316; }
  .meta { font-size: 9px; color: #78716c; margin: 0 0 12px; }
  .faixa { width: 100%; margin: 0 0 12px; background: #fafaf9; border: 1px solid #e7e5e4; }
  .faixa td { padding: 8px 10px; border-right: 1px solid #e7e5e4; width: 33%; }
  .faixa td.ultima { border-right: 0; }
  .faixa .rotulo { font-size: 8px; letter-spacing: 0.08em; text-transform: uppercase; color: #a8a29e; margin: 0 0 2px; }
  .faixa .valor { font-size: 10px; color: #111111; margin: 0; }
  .passo { width: 100%; margin: 0 0 4px; }
  .passo td { border: 0; padding: 3px 0; }
  .passo .n { width: 18px; font-size: 11px; font-weight: bold; color: #f97316; }
  .metodo { font-family: DejaVu Sans Mono, monospace; font-size: 8px; font-weight: bold; color: #ffffff; background: #111111; padding: 2px 5px; }
  .http { font-family: DejaVu Sans Mono, monospace; font-weight: bold; }
  .ok { color: #15803d; }
  .alerta { color: #b45309; }
  .erro { color: #b91c1c; }
  .nota { font-size: 9.5px; color: #44403c; background: #fff7ed; border: 1px solid #ffedd5; padding: 7px 9px; margin: 0 0 8px; }
</style>
</head>
<body>
  <table class="topo">
    <tr>
      <td class="marca">{$marca}</td>
      <td class="kicker">Documento técnico<br>para a InfoKings</td>
    </tr>
  </table>
  <p class="titulo">Integração da catraca</p>
  <p class="subtitulo">IKAcesso Escola chama o EducaTudo. Entrada, saída e falta do aluno.</p>
  <div class="traco"><span></span></div>
  <p class="meta">Gerado em {$hoje}. Forma A, por HTTPS. O token desta escola não entra neste PDF.</p>

  <table class="faixa">
    <tr>
      <td>
        <p class="rotulo">Quem chama</p>
        <p class="valor">IKAcesso, no servidor da escola</p>
      </td>
      <td>
        <p class="rotulo">Código do aluno</p>
        <p class="valor">Matrícula escolar</p>
      </td>
      <td class="ultima">
        <p class="rotulo">Credencial</p>
        <p class="valor">Token à parte, 64 caracteres</p>
      </td>
    </tr>
  </table>

  <h2>1. Como funciona</h2>
  <p>A catraca não espera resposta na hora da passagem. O evento entra numa fila local e segue quando a internet volta. A licença é habilitada pela Infokings, por escola, depois dos endereços e do token.</p>
  <table class="passo">
    <tr><td class="n">1</td><td>A escola cria a integração no EducaTudo, provedor InfoKings. O código do aluno é a matrícula escolar.</td></tr>
    <tr><td class="n">2</td><td>O token vai para a Infokings por um canal seguro, separado deste PDF. Ele aparece uma vez na tela. Gerar de novo invalida o anterior.</td></tr>
    <tr><td class="n">3</td><td>O IKAcesso busca alunos, turmas e responsáveis e grava no banco dele.</td></tr>
    <tr><td class="n">4</td><td>Cada entrada ou saída é enviada em lote. O EducaTudo grava a passagem e atualiza a chamada do dia.</td></tr>
    <tr><td class="n">5</td><td>Quem não entra até o corte depois da primeira aula recebe falta. Uma entrada posterior recalcula o dia.</td></tr>
  </table>

  <h2>2. Credencial</h2>
  <p>Em todas as chamadas, um dos headers:</p>
  <pre>Authorization: Bearer &lt;token&gt;
X-API-Key: &lt;token&gt;</pre>
  <table class="dados">
    <tr><th style="width:12%">HTTP</th><th>Quando</th><th style="width:34%">O que o IKAcesso faz</th></tr>
    <tr><td class="http ok">200</td><td>Aceito, duplicado ou aluno não encontrado. A passagem fica gravada.</td><td>Não reenvia</td></tr>
    <tr><td class="http alerta">400</td><td>JSON inválido, lote vazio, lote acima de 500 ou todos os eventos recusados.</td><td>Não reenvia</td></tr>
    <tr><td class="http erro">401</td><td>Token ausente ou inválido.</td><td>Para, guarda a fila e pede token novo</td></tr>
    <tr><td class="http erro">403</td><td>Módulo de presença desligado nesta escola.</td><td>Para</td></tr>
    <tr><td class="http erro">500</td><td>Falha ao gravar.</td><td>Tenta de novo depois</td></tr>
  </table>

  <h2>3. Endereços desta escola</h2>
  <table class="dados">
    <tr><th style="width:22%">Uso</th><th style="width:14%">Método</th><th>Endereço</th></tr>
    <tr><td>Passagens</td><td><span class="metodo">POST</span></td><td>{$passagens}</td></tr>
    <tr><td>Alunos</td><td><span class="metodo">GET</span></td><td>{$alunos}</td></tr>
    <tr><td>Turmas</td><td><span class="metodo">GET</span></td><td>{$turmas}</td></tr>
    <tr><td>Responsáveis</td><td><span class="metodo">GET</span></td><td>{$responsaveis}</td></tr>
  </table>
  <p>Até 500 passagens por POST. Cadastro paginado: <code>por_pagina</code> padrão 100, máximo 200. <code>alterados_desde</code> é opcional, em ISO-8601, e traz só o que mudou.</p>
  <div class="nota">O campo <code>codigo</code> e o <code>codigo_aluno</code> das passagens são a matrícula escolar. A lista traz só aluno ativo com matrícula cadastrada, e o total é a quantidade dessa lista. Quem saiu da escola ou não tem matrícula não aparece. Não enviamos CPF, foto, endereço nem senha. Funcionário da catraca não entra nesta API.</div>

  <h2>4. Passagens</h2>
  <p>Corpo em lista JSON. Um objeto único também é aceito.</p>
  <pre>[
  {
    "id_evento": "ik-625324",
    "codigo_aluno": "20250123",
    "operacao": "ENTRADA",
    "data_hora": "2026-11-30T07:12:45-03:00",
    "local": "Portaria principal",
    "forma": "facial"
  }
]</pre>
  <table class="dados">
    <tr><th style="width:22%">Campo</th><th style="width:16%">Obrigatório</th><th>Uso</th></tr>
    <tr><td><code>id_evento</code></td><td>sim</td><td>Idempotência. O mesmo valor não grava a passagem duas vezes.</td></tr>
    <tr><td><code>codigo_aluno</code></td><td>sim</td><td>Matrícula escolar. Zeros à esquerda casam se houver um único aluno com aquele número.</td></tr>
    <tr><td><code>operacao</code></td><td>sim</td><td>ENTRADA ou SAIDA. Também E, S, EM e SM.</td></tr>
    <tr><td><code>data_hora</code></td><td>sim</td><td>ISO-8601 com fuso. Vale a hora da catraca, mesmo se o POST atrasar.</td></tr>
    <tr><td><code>local</code>, <code>forma</code></td><td>não</td><td>Nome da portaria e cartao, facial ou manual.</td></tr>
  </table>
  <pre>{
  "success": true,
  "aceitos": 1,
  "duplicados": 0,
  "sem_aluno": 0,
  "recusados": 0,
  "resultados": [
    { "id_evento": "ik-625324", "status": "aceito", "aluno_id": 12 }
  ]
}</pre>
  <p><code>status</code> de cada item: aceito, duplicado, aluno_nao_encontrado ou recusado. Aluno não encontrado responde 200 de propósito: a passagem não se perde e não cai em outro aluno.</p>

  <h2>5. Cadastros</h2>
  <h3>Alunos</h3>
  <p>GET com <code>pagina</code>, <code>por_pagina</code> e, se quiser, <code>alterados_desde</code>.</p>
  <pre>{
  "pagina": 1,
  "total_paginas": 1,
  "total": 1,
  "alunos": [
    {
      "codigo": "20250123",
      "nome": "Ana Souza",
      "situacao": "ativo",
      "turma": {
        "codigo": "15",
        "nome": "5º ano A",
        "turno": "manha",
        "periodo_letivo": "2026"
      },
      "nascimento": "2016-04-12",
      "cartao": "23316"
    }
  ]
}</pre>
  <p><code>cartao</code> e <code>nascimento</code> só vêm quando existem. Turno: manha, tarde, noite ou integral.</p>
  <h3>Turmas</h3>
  <pre>{
  "pagina": 1,
  "total_paginas": 1,
  "total": 1,
  "turmas": [
    {
      "codigo": "15",
      "nome": "5º ano A",
      "turno": "manha",
      "periodo_letivo": "2026",
      "situacao": "ativo"
    }
  ]
}</pre>
  <h3>Responsáveis</h3>
  <pre>{
  "pagina": 1,
  "total_paginas": 1,
  "total": 1,
  "responsaveis": [
    {
      "codigo": "45",
      "nome": "Maria Souza",
      "situacao": "ativo",
      "telefone": "21999999999",
      "alunos": ["20250123"],
      "tipo_autorizacao": "retirada"
    }
  ]
}</pre>
  <p><code>tipo_autorizacao: retirada</code> só quando o vínculo permite retirar o aluno. <code>alunos</code> usa o mesmo código da lista de alunos.</p>

  <h2>6. O que a passagem faz no aluno</h2>
  <p>A entrada e a saída do dia são cruzadas com a grade de aulas. O resultado em cada aula pode ser presente, atraso, saída antecipada ou falta. Falta justificada e chamada marcada à mão pelo professor não são sobrescritas. Quem não tem nenhuma entrada até o corte depois da primeira aula fica com falta nas aulas daquele dia.</p>

  <h2>7. Roteiro de homologação</h2>
  <p>No Postman, o request Passagem envia uma pessoa por vez. Preencha <code>codigo_aluno</code> com a matrícula escolar de quem passou. O token da integração InfoKings HML já vai na collection. Exemplos de matrícula para a escola de teste:</p>
  <table class="dados">
    <tr><th style="width:16%">Matrícula</th><th style="width:28%">Pessoa</th><th>Teste</th></tr>
    <tr><td class="num">20260001</td><td>Ana Souza Teste</td><td>Entrada 03/12/2026 07:05 e saída 12:10. id_evento ik-hml-ana-entrada e ik-hml-ana-saida.</td></tr>
    <tr><td class="num">20260002</td><td>Bruno Lima Teste</td><td>Entrada 07:18. id_evento ik-hml-bruno-entrada.</td></tr>
    <tr><td class="num">20260003</td><td>Carla Dias Teste</td><td>Entrada com data de 02/12/2026 13:02. id_evento ik-hml-carla-atrasada.</td></tr>
    <tr><td class="num">99900099</td><td>não cadastrar</td><td>id_evento ik-hml-inexistente. Resposta aluno_nao_encontrado.</td></tr>
  </table>
  <p>Reenviar <code>ik-hml-ana-entrada</code> deve voltar <code>duplicado</code>. Um lote sem <code>id_evento</code> e com operação LIBERADO deve voltar 400.</p>
  <p>Cadastre as três primeiras matrículas na escola de teste se a chamada do dia precisar mudar. O 99900099 fica sem cadastro.</p>

  <h2>8. Outro fornecedor</h2>
  <p>O mesmo token serve em <code>{$generico}</code>, sem o sufixo /infokings. O corpo pode usar <code>id_externo</code> ou <code>id_evento</code>, e <code>tipo</code> (entrada/saida) ou <code>operacao</code>.</p>
</body>
</html>
HTML;
    }
}

if (!class_exists('PresencaGuiaPdfService', false) && class_exists(__NAMESPACE__ . '\\PresencaGuiaPdfService', false)) {
    class_alias(__NAMESPACE__ . '\\PresencaGuiaPdfService', 'PresencaGuiaPdfService');
}
