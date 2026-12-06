<?php
/**
 * Modelos padrão da plataforma. A escola pode criar versões próprias (educamail_modelos);
 * sem versão própria ativa, vale o padrão. Variáveis: {{nome}}; as terminadas em _url só aceitam http(s).
 */
return [
    'educamail.teste' => [
        'modulo' => 'educamail',
        'rotulo' => 'Envio de teste da configuração',
        'versao' => 1,
        'variaveis' => ['nome_escola', 'modalidade', 'data_hora'],
        'assunto' => 'Teste de e-mail — {{nome_escola}}',
        'html' => '<p>Olá!</p><p>Este é um envio de teste do EducaMail da escola <strong>{{nome_escola}}</strong>.</p>'
            . '<p>Modalidade: {{modalidade}}<br>Enviado em: {{data_hora}}</p>'
            . '<p>Se você recebeu esta mensagem, a configuração de envio está funcionando.</p>',
        'texto' => "Olá!\n\nEste é um envio de teste do EducaMail da escola {{nome_escola}}.\nModalidade: {{modalidade}}\nEnviado em: {{data_hora}}\n\nSe você recebeu esta mensagem, a configuração de envio está funcionando.",
    ],
    'auth.recuperacao_senha' => [
        'modulo' => 'auth',
        'rotulo' => 'Recuperação de senha',
        'versao' => 1,
        'variaveis' => ['nome', 'nome_escola', 'link_url', 'validade'],
        'assunto' => 'Recuperação de senha — {{nome_escola}}',
        'html' => '<p>Olá, <strong>{{nome}}</strong>!</p>'
            . '<p>Recebemos um pedido para redefinir sua senha em {{nome_escola}}.</p>'
            . '<p><a href="{{link_url}}">Redefinir minha senha</a></p>'
            . '<p>O link vale por {{validade}}. Se você não pediu a troca, ignore este e-mail.</p>',
        'texto' => "Olá, {{nome}}!\n\nRecebemos um pedido para redefinir sua senha em {{nome_escola}}.\nAbra o link: {{link_url}}\n\nO link vale por {{validade}}. Se você não pediu a troca, ignore este e-mail.",
    ],
];
