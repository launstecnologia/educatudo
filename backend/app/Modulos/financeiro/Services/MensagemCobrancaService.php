<?php

namespace App\Modulos\Financeiro\Services;

/**
 * Modelos de mensagem da régua de cobrança (WhatsApp, SMS e e-mail).
 * Sem acesso a banco: catálogo de tipos, canais e variáveis, textos padrão,
 * renderização, higienização do HTML do editor e validação.
 */
final class MensagemCobrancaService
{
    public const TIPOS = ['lembrete', 'boleto', 'cobranca'];
    public const CANAIS = ['whatsapp', 'sms', 'email'];

    public const LIMITE_SMS = 160;
    public const LIMITE_WHATSAPP = 4096;
    public const LIMITE_ASSUNTO = 200;
    public const LIMITE_EMAIL_HTML = 20000;

    private const HREF_PERMITIDO = '~^(https?://[^\s"\'<>]+|mailto:[^\s"\'<>]+|\{link_portal\})$~i';

    /** @return array<string,array{rotulo:string,descricao:string,sentido:string,dias_min:int,dias_max:int}> */
    public static function tipos(): array
    {
        return [
            'lembrete' => [
                'rotulo' => 'Lembrete',
                'descricao' => 'Aviso antes do vencimento.',
                'sentido' => 'antes',
                'dias_min' => 0,
                'dias_max' => 60,
            ],
            'boleto' => [
                'rotulo' => 'Envio do boleto',
                'descricao' => 'Mensagem com o boleto, antes do vencimento.',
                'sentido' => 'antes',
                'dias_min' => 0,
                'dias_max' => 60,
            ],
            'cobranca' => [
                'rotulo' => 'Cobrança',
                'descricao' => 'Aviso depois do vencimento, enquanto a parcela estiver em aberto.',
                'sentido' => 'depois',
                'dias_min' => 1,
                'dias_max' => 365,
            ],
        ];
    }

    /** @return array<string,array{rotulo:string,icone:string,limite:int|null}> */
    public static function canais(): array
    {
        return [
            'whatsapp' => ['rotulo' => 'WhatsApp', 'icone' => 'fa-brands fa-whatsapp', 'limite' => self::LIMITE_WHATSAPP],
            'sms' => ['rotulo' => 'SMS', 'icone' => 'fa-solid fa-comment-sms', 'limite' => self::LIMITE_SMS],
            'email' => ['rotulo' => 'E-mail', 'icone' => 'fa-solid fa-envelope', 'limite' => null],
        ];
    }

    /**
     * Variáveis que o texto pode usar. "tipos" = null vale para todos os tipos.
     * "link" = no e-mail o botão do editor insere um link em vez de texto solto.
     *
     * @return array<string,array{rotulo:string,exemplo:string,tipos:list<string>|null,link:bool}>
     */
    public static function variaveis(): array
    {
        return [
            'responsavel_nome' => ['rotulo' => 'Nome do responsável', 'exemplo' => 'Carlos Souza', 'tipos' => null, 'link' => false],
            'aluno_nome' => ['rotulo' => 'Nome do aluno', 'exemplo' => 'Maria Souza', 'tipos' => null, 'link' => false],
            'descricao' => ['rotulo' => 'Descrição da parcela', 'exemplo' => 'Mensalidade de março', 'tipos' => null, 'link' => false],
            'valor' => ['rotulo' => 'Valor da parcela', 'exemplo' => '850,00', 'tipos' => null, 'link' => false],
            'data_vencimento' => ['rotulo' => 'Data de vencimento', 'exemplo' => '10/03/2027', 'tipos' => null, 'link' => false],
            'escola_nome' => ['rotulo' => 'Nome da escola', 'exemplo' => 'Escola Exemplo', 'tipos' => null, 'link' => false],
            'link_portal' => ['rotulo' => 'Link do portal dos pais', 'exemplo' => 'https://escola.educatudo.com/pais', 'tipos' => null, 'link' => true],
            'dias_para_vencer' => ['rotulo' => 'Dias até o vencimento', 'exemplo' => '3', 'tipos' => ['lembrete', 'boleto'], 'link' => false],
            'linha_digitavel' => ['rotulo' => 'Linha digitável do boleto', 'exemplo' => '00190.00009 01234.567890 12345.678901 1 98760000085000', 'tipos' => ['boleto'], 'link' => false],
            'dias_atraso' => ['rotulo' => 'Dias de atraso', 'exemplo' => '5', 'tipos' => ['cobranca'], 'link' => false],
            'valor_atualizado' => ['rotulo' => 'Valor com multa e juros', 'exemplo' => '902,50', 'tipos' => ['cobranca'], 'link' => false],
            'multa' => ['rotulo' => 'Multa', 'exemplo' => '17,00', 'tipos' => ['cobranca'], 'link' => false],
            'juros' => ['rotulo' => 'Juros', 'exemplo' => '35,50', 'tipos' => ['cobranca'], 'link' => false],
        ];
    }

    /** @return array<string,array{rotulo:string,exemplo:string,tipos:list<string>|null,link:bool}> */
    public static function variaveisDoTipo(string $tipo): array
    {
        return array_filter(
            self::variaveis(),
            static fn (array $v): bool => $v['tipos'] === null || in_array($tipo, $v['tipos'], true)
        );
    }

    /**
     * Valores de exemplo para a prévia e para a contagem do SMS.
     *
     * @param array<string,string> $sobrescrever
     * @return array<string,string>
     */
    public static function exemplos(array $sobrescrever = []): array
    {
        $valores = [];
        foreach (self::variaveis() as $chave => $variavel) {
            $valores[$chave] = $variavel['exemplo'];
        }
        return array_merge($valores, array_intersect_key($sobrescrever, $valores));
    }

    /** @return array{assunto:?string,corpo:string} */
    public static function padrao(string $tipo, string $canal): array
    {
        $padroes = [
            'lembrete' => [
                'whatsapp' => [null, "Olá, {responsavel_nome}! Passando para lembrar que a parcela *{descricao}* de *{aluno_nome}* vence em *{data_vencimento}*, no valor de *R$ {valor}*.\n\nSe o pagamento já foi feito, desconsidere esta mensagem.\n\n{escola_nome}"],
                'sms' => [null, '{escola_nome}: a parcela de {aluno_nome} vence em {data_vencimento} (R$ {valor}). Se ja pagou, desconsidere.'],
                'email' => ['Lembrete: {descricao} vence em {data_vencimento}', '<p>Olá, {responsavel_nome}!</p><p>Lembramos que a parcela <strong>{descricao}</strong> de <strong>{aluno_nome}</strong> vence em <strong>{data_vencimento}</strong>, no valor de <strong>R$ {valor}</strong>.</p><p>Se o pagamento já foi realizado, desconsidere este e-mail.</p><p>{escola_nome}</p>'],
            ],
            'boleto' => [
                'whatsapp' => [null, "Olá, {responsavel_nome}! O boleto de *{descricao}* ({aluno_nome}) está disponível.\n\nVencimento: *{data_vencimento}*\nValor: *R$ {valor}*\n\nLinha digitável:\n{linha_digitavel}\n\nVocê também encontra o boleto no portal: {link_portal}\n\n{escola_nome}"],
                'sms' => [null, '{escola_nome}: boleto de {aluno_nome} disponivel. Venc. {data_vencimento}, R$ {valor}. Acesse: {link_portal}'],
                'email' => ['Boleto disponível: {descricao}', '<p>Olá, {responsavel_nome}!</p><p>O boleto de <strong>{descricao}</strong> de <strong>{aluno_nome}</strong> já está disponível.</p><p>Vencimento: <strong>{data_vencimento}</strong><br>Valor: <strong>R$ {valor}</strong></p><p>Linha digitável:<br>{linha_digitavel}</p><p><a href="{link_portal}">Abrir o portal para ver o boleto</a></p><p>{escola_nome}</p>'],
            ],
            'cobranca' => [
                'whatsapp' => [null, "Olá, {responsavel_nome}. A parcela *{descricao}* de {aluno_nome}, vencida em {data_vencimento}, segue em aberto ({dias_atraso} dias de atraso).\n\nValor atualizado: *R$ {valor_atualizado}*\n\nPara regularizar, acesse {link_portal} ou fale com a secretaria. Se já pagou, desconsidere.\n\n{escola_nome}"],
                'sms' => [null, '{escola_nome}: parcela de {aluno_nome} vencida em {data_vencimento} segue em aberto. Regularize: {link_portal}'],
                'email' => ['Parcela em atraso: {descricao}', '<p>Olá, {responsavel_nome}.</p><p>A parcela <strong>{descricao}</strong> de <strong>{aluno_nome}</strong>, vencida em <strong>{data_vencimento}</strong>, segue em aberto há <strong>{dias_atraso} dias</strong>.</p><p>Valor atualizado: <strong>R$ {valor_atualizado}</strong></p><p>Para regularizar, <a href="{link_portal}">acesse o portal</a> ou fale com a secretaria. Se o pagamento já foi feito, desconsidere este e-mail.</p><p>{escola_nome}</p>'],
            ],
        ];
        [$assunto, $corpo] = $padroes[$tipo][$canal] ?? [null, ''];
        return ['assunto' => $assunto, 'corpo' => $corpo];
    }

    /**
     * Troca {variavel} pelo valor. Variável que não existe fica como está.
     * No e-mail os valores são escapados; o texto do modelo já passou pela higienização.
     *
     * @param array<string,scalar|null> $valores
     */
    public static function renderizar(string $texto, array $valores, string $canal): string
    {
        $conhecidas = self::variaveis();
        return (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            static function (array $m) use ($valores, $conhecidas, $canal): string {
                if (!isset($conhecidas[$m[1]])) {
                    return $m[0];
                }
                $valor = (string) ($valores[$m[1]] ?? '');
                return $canal === 'email' ? htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') : $valor;
            },
            $texto
        );
    }

    /**
     * Variáveis do texto que não existem para o tipo (ex.: {dias_atraso} num lembrete).
     *
     * @return list<string>
     */
    public static function variaveisInvalidas(string $texto, string $tipo): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $texto, $achadas);
        $validas = self::variaveisDoTipo($tipo);
        $invalidas = [];
        foreach (array_unique($achadas[1]) as $chave) {
            if (!isset($validas[$chave])) {
                $invalidas[] = $chave;
            }
        }
        return $invalidas;
    }

    public static function higienizarTexto(string $texto): string
    {
        $texto = (string) @iconv('UTF-8', 'UTF-8//IGNORE', $texto);
        $texto = str_replace(["\r\n", "\r"], "\n", strip_tags($texto));
        $texto = preg_replace("/\n{3,}/", "\n\n", $texto) ?? $texto;
        return trim($texto);
    }

    public static function higienizarAssunto(string $assunto): string
    {
        $assunto = (string) @iconv('UTF-8', 'UTF-8//IGNORE', $assunto);
        $assunto = preg_replace('/\s+/u', ' ', strip_tags($assunto)) ?? $assunto;
        return trim($assunto);
    }

    /**
     * Mantém só o que o e-mail precisa: parágrafos, negrito, itálico, sublinhado, listas, títulos,
     * citação, quebra de linha e link (http, https, mailto ou {variavel}). O resto é descartado.
     */
    public static function higienizarEmail(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $permitidas = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'span'];
        $descartadas = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'svg', 'math', 'link', 'meta', 'head', 'title'];

        $usarErrosInternos = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="utf-8" ?><body>' . $html . '</body>', LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($usarErrosInternos);

        $corpo = $dom->getElementsByTagName('body')->item(0);
        if (!$corpo instanceof \DOMElement) {
            return '';
        }
        self::limparNo($corpo, $permitidas, $descartadas);

        $saida = '';
        foreach (iterator_to_array($corpo->childNodes) as $filho) {
            $saida .= $dom->saveHTML($filho);
        }
        // O serializador escapa { e } dentro do href; a variável precisa voltar ao formato {nome}.
        $saida = preg_replace('/%7B([a-z_]+)%7D/i', '{$1}', $saida) ?? $saida;
        return trim($saida);
    }

    /**
     * @param list<string> $permitidas
     * @param list<string> $descartadas
     */
    private static function limparNo(\DOMNode $no, array $permitidas, array $descartadas): void
    {
        foreach (iterator_to_array($no->childNodes) as $filho) {
            if ($filho instanceof \DOMComment) {
                $no->removeChild($filho);
                continue;
            }
            if (!$filho instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($filho->tagName);
            if (in_array($tag, $descartadas, true)) {
                $no->removeChild($filho);
                continue;
            }
            self::limparNo($filho, $permitidas, $descartadas);
            if (!in_array($tag, $permitidas, true)) {
                self::desembrulhar($no, $filho);
                continue;
            }
            $href = $tag === 'a' ? trim($filho->getAttribute('href')) : '';
            foreach (iterator_to_array($filho->attributes) as $atributo) {
                $filho->removeAttribute($atributo->name);
            }
            if ($tag === 'a') {
                if (preg_match(self::HREF_PERMITIDO, $href) !== 1) {
                    self::desembrulhar($no, $filho);
                    continue;
                }
                $filho->setAttribute('href', $href);
                $filho->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }

    /** Remove a tag e mantém o conteúdo dela no lugar. */
    private static function desembrulhar(\DOMNode $pai, \DOMElement $elemento): void
    {
        while ($elemento->firstChild !== null) {
            $pai->insertBefore($elemento->firstChild, $elemento);
        }
        $pai->removeChild($elemento);
    }

    /**
     * Higieniza o que veio do formulário e valida. Em caso de erro, o texto higienizado ainda serve de rascunho.
     *
     * @return array{assunto:?string,corpo:string,erros:list<string>}
     */
    public static function prepararParaSalvar(string $tipo, string $canal, string $assuntoBruto, string $corpoBruto): array
    {
        if ($canal === 'email') {
            $corpo = self::higienizarEmail($corpoBruto);
            $assunto = self::higienizarAssunto($assuntoBruto);
        } else {
            $corpo = self::higienizarTexto($corpoBruto);
            $assunto = null;
        }
        return ['assunto' => $assunto, 'corpo' => $corpo, 'erros' => self::validar($tipo, $canal, $assunto, $corpo)];
    }

    /**
     * Erros de validação de um modelo. Lista vazia = pode salvar.
     * No SMS o limite vale para o texto com os dados de exemplo; nomes maiores podem passar disso.
     *
     * @return list<string>
     */
    public static function validar(string $tipo, string $canal, ?string $assunto, string $corpo): array
    {
        $erros = [];
        if (!in_array($tipo, self::TIPOS, true) || !in_array($canal, self::CANAIS, true)) {
            return ['Tipo ou canal de mensagem inválido.'];
        }
        $rotuloCanal = self::canais()[$canal]['rotulo'];
        if (trim(strip_tags($corpo)) === '') {
            $erros[] = $rotuloCanal . ': o texto da mensagem não pode ficar vazio.';
        }
        if ($canal === 'email') {
            if (trim((string) $assunto) === '') {
                $erros[] = 'E-mail: informe o assunto.';
            } elseif (mb_strlen((string) $assunto) > self::LIMITE_ASSUNTO) {
                $erros[] = 'E-mail: o assunto passa de ' . self::LIMITE_ASSUNTO . ' caracteres.';
            }
            if (mb_strlen($corpo) > self::LIMITE_EMAIL_HTML) {
                $erros[] = 'E-mail: o texto está grande demais.';
            }
        }
        if ($canal === 'whatsapp' && mb_strlen($corpo) > self::LIMITE_WHATSAPP) {
            $erros[] = 'WhatsApp: o texto passa de ' . self::LIMITE_WHATSAPP . ' caracteres.';
        }
        if ($canal === 'sms') {
            $estimado = mb_strlen(self::renderizar($corpo, self::exemplos(), 'sms'));
            if ($estimado > self::LIMITE_SMS) {
                $erros[] = 'SMS: o texto com dados de exemplo tem ' . $estimado . ' caracteres e o limite é ' . self::LIMITE_SMS . '.';
            }
        }
        $invalidas = self::variaveisInvalidas(trim((string) $assunto . ' ' . $corpo), $tipo);
        if ($invalidas !== []) {
            $erros[] = $rotuloCanal . ': variável não disponível neste tipo de mensagem: {' . implode('}, {', $invalidas) . '}.';
        }
        return $erros;
    }
}
