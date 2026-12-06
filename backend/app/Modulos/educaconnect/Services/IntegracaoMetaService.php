<?php

namespace App\Modulos\EducaConnect\Services;

use RuntimeException;

final class IntegracaoMetaService implements EnvioMetaInterface, ModeloMetaInterface
{
    public static function variavel(string $nome): string
    {
        return trim((string) ($_ENV[$nome] ?? (getenv($nome) ?: ($GLOBALS['env'][$nome] ?? ''))));
    }

    public static function validarAssinatura(string $corpo, string $assinatura, string $segredo): bool
    {
        return $segredo !== '' && hash_equals('sha256=' . hash_hmac('sha256', $corpo, $segredo), $assinatura);
    }

    public static function cifrar(string $texto): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, self::chave()));
    }

    public static function decifrar(string $valor): string
    {
        $dados = base64_decode($valor, true);
        if ($dados === false || strlen($dados) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new RuntimeException('Credencial inválida.');
        }
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $nonce = substr($dados, 0, $n);
        $caixa = substr($dados, $n);
        foreach (self::chavesLeitura() as $chave) {
            $texto = sodium_crypto_secretbox_open($caixa, $nonce, $chave);
            if ($texto !== false) {
                return $texto;
            }
        }
        throw new RuntimeException('Falha na validação da credencial.');
    }

    private static function chave(): string
    {
        // Deriva da MASTER_ENCRYPTION_KEY já existente — sem variável EDUCACONNECT_* no .env.
        $master = \App\Core\MasterSecretVault::getKey();
        $derivada = hash_hkdf(
            'sha256',
            $master,
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            'educaconnect-credencial-v1'
        );
        if (!is_string($derivada) || strlen($derivada) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Não foi possível derivar a chave de proteção do EducaConnect.');
        }
        return $derivada;
    }

    /** @return list<string> */
    private static function chavesLeitura(): array
    {
        $chaves = [self::chave()];
        // Compat: credenciais antigas cifradas com EDUCACONNECT_CHAVE_V1 (pode remover do .env após regravar).
        $legado = self::variavel('EDUCACONNECT_CHAVE_V1');
        if ($legado !== '') {
            $bin = base64_decode($legado, true);
            if (is_string($bin) && strlen($bin) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                $chaves[] = $bin;
            }
        }
        return $chaves;
    }

    public function enviarTexto(string $numero, string $token, string $destino, string $texto, string $referencia): array
    {
        return $this->transmitir($numero,$token,$destino,['type'=>'text','text'=>['body'=>$texto]],$referencia);
    }

    public function enviarModelo(string $numero, string $token, string $destino, array $modelo, string $referencia): array
    {
        $template = ['name'=>$modelo['nome'], 'language'=>['code'=>$modelo['idioma']]];
        if ($modelo['parametros']) {
            $template['components'] = [['type'=>'body','parameters'=>array_map(
                static fn(string $valor): array => ['type'=>'text','text'=>$valor], $modelo['parametros']
            )]];
        }
        return $this->transmitir($numero,$token,$destino,['type'=>'template','template'=>$template],$referencia);
    }

    public function carregarMidia(string $numero,string $token,string $arquivo,string $mime): string
    {
        $http = curl_init($this->urlGraph($numero,'media'));
        curl_setopt_array($http,[CURLOPT_POSTFIELDS=>['messaging_product'=>'whatsapp','type'=>$mime,
            'file'=>new \CURLFile($arquivo,$mime,'anexo')],CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_CONNECTTIMEOUT=>5]);
        $corpo = curl_exec($http);
        $status = curl_getinfo($http,CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $id = is_string($corpo) ? (json_decode($corpo,true)['id'] ?? '') : '';
        if ($status !== 200 || !ctype_digit((string) $id)) throw new RuntimeException('A Meta não confirmou o upload.');
        return (string) $id;
    }

    public function enviarMidia(string $numero,string $token,string $destino,array $dados,string $referencia): array
    {
        $tipo = $dados['tipo'];
        return $this->transmitir($numero,$token,$destino,['type'=>$tipo,$tipo=>['id'=>$dados['id']]],$referencia);
    }

    public function baixarMidia(string $numero,string $token,string $id,string $arquivo): void
    {
        if (!ctype_digit($numero) || !ctype_digit($id)) throw new RuntimeException('Mídia inválida.');
        $http = curl_init(rtrim($this->urlGraph($id,''),'/').'?phone_number_id='.$numero);
        curl_setopt_array($http,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
        $resposta = curl_exec($http);
        $status = curl_getinfo($http,CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $info = is_string($resposta) ? json_decode($resposta,true) : [];
        $url = $info['url'] ?? '';
        $host = strtolower((string) parse_url($url,PHP_URL_HOST));
        if ($status !== 200 || parse_url($url,PHP_URL_SCHEME) !== 'https' || parse_url($url,PHP_URL_USER) !== null ||
            parse_url($url,PHP_URL_PORT) !== null || !in_array($host,['lookaside.fbsbx.com','lookaside.facebook.com'],true) ||
            ($info['file_size'] ?? 0)>MidiaService::LIMITE) throw new RuntimeException('Mídia indisponível para download.');
        $destino = fopen($arquivo,'wb');
        $bytes = 0;
        $http = curl_init($url);
        curl_setopt_array($http,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_TIMEOUT=>30,
            CURLOPT_WRITEFUNCTION=>static function ($curl,string $trecho) use ($destino,&$bytes): int {
                $bytes += strlen($trecho);
                return $bytes > MidiaService::LIMITE ? 0 : (int) fwrite($destino,$trecho);
            }]);
        try {
            if (!curl_exec($http) || curl_getinfo($http,CURLINFO_RESPONSE_CODE)!==200) throw new RuntimeException('Download interrompido.');
        } finally {
            fclose($destino);
            curl_close($http);
        }
    }

    public function modelos(string $conta, string $token): array
    {
        if (!ctype_digit($conta)) {
            throw new RuntimeException('Conta inválida.');
        }
        $base = $this->urlGraph($conta,'message_templates');
        $modelos = [];
        $cursor = '';
        do {
            $http = curl_init($base . '?' . http_build_query(['fields'=>'name,language,status,category,components','limit'=>100,'after'=>$cursor]));
            curl_setopt_array($http,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12]);
            $corpo = curl_exec($http);
            $status = curl_getinfo($http,CURLINFO_RESPONSE_CODE);
            curl_close($http);
            $dados = is_string($corpo) ? json_decode($corpo,true) : null;
            if ($status !== 200 || !is_array($dados['data'] ?? null)) {
                throw new RuntimeException('A consulta de templates falhou.');
            }
            foreach ($dados['data'] as $modelo) {
                if (($modelo['status'] ?? '') !== 'APPROVED') continue;
                $componentes = $modelo['components'] ?? [];
                $corpos = array_filter($componentes, static fn($c) => ($c['type'] ?? '') === 'BODY');
                if (count($corpos) !== 1 || array_diff(array_column($componentes,'type'), ['BODY','FOOTER'])) continue;
                $texto = (string) reset($corpos)['text'];
                preg_match_all('/\{\{(.*?)\}\}/', $texto, $marcas);
                $indices = array_values(array_unique($marcas[1]));
                if ($indices && $indices !== array_map('strval', range(1,count($indices)))) continue;
                $modelos[] = ['nome'=>$modelo['name'],'idioma'=>$modelo['language'],'categoria'=>strtolower($modelo['category']),
                    'texto'=>$texto,'quantidade'=>count($indices)];
            }
            $proximo = empty($dados['paging']['next']) ? '' : (string) ($dados['paging']['cursors']['after'] ?? '');
            if ($proximo !== '' && $cursor === $proximo) throw new RuntimeException('Paginação inválida.');
            $cursor = $proximo;
        } while ($cursor !== '');
        return $modelos;
    }

    private function transmitir(string $numero, string $token, string $destino, array $conteudo, string $referencia): array
    {
        if (!ctype_digit($numero) || !ctype_digit($destino)) {
            throw new RuntimeException('Configuração de envio inválida.');
        }
        $http = curl_init($this->urlGraph($numero, 'messages'));
        curl_setopt_array($http, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'messaging_product' => 'whatsapp', 'to' => $destino, 'biz_opaque_callback_data' => $referencia,
            ] + $conteudo, JSON_THROW_ON_ERROR),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $resposta = curl_exec($http);
        $status = curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $dados = is_string($resposta) ? json_decode($resposta, true) : null;
        $id = $dados['messages'][0]['id'] ?? null;
        if ($status === 200 && is_string($id) && $id !== '') {
            return ['estado' => 'accepted', 'id' => $id];
        }
        return ['estado' => $status >= 400 && $status < 500 ? 'failed' : 'unknown', 'id' => null];
    }

    public function trocarCodigo(string $codigo): string
    {
        if ($codigo === '' || strlen($codigo) > 4096) {
            throw new RuntimeException('Código de autorização inválido.');
        }
        $http = curl_init($this->urlGraph('oauth', 'access_token'));
        curl_setopt_array($http, [
            CURLOPT_POSTFIELDS => http_build_query([
                'client_id' => self::variavel('EDUCACONNECT_APP_ID'),
                'client_secret' => self::variavel('EDUCACONNECT_APP_SECRET'),
                'code' => $codigo,
            ]),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $corpo = curl_exec($http);
        $status = curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $dados = is_string($corpo) ? json_decode($corpo, true) : null;
        if ($status !== 200 || empty($dados['access_token'])) {
            throw new RuntimeException('A autorização expirou ou foi recusada. Reabra o cadastro na Meta.');
        }
        return (string) $dados['access_token'];
    }

    public function assinarConta(string $conta, string $token): void
    {
        if (!ctype_digit($conta) || $token === '' || strpbrk($token, "\r\n") !== false) {
            throw new RuntimeException('Credencial da conta inválida.');
        }
        $http = curl_init($this->urlGraph($conta, 'subscribed_apps'));
        curl_setopt_array($http, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $corpo = curl_exec($http);
        $status = curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $resultado = is_string($corpo) ? json_decode($corpo, true) : null;
        if ($status !== 200 || ($resultado['success'] ?? null) !== true) {
            throw new RuntimeException('A Meta não confirmou a assinatura. Verifique o aplicativo e a permissão de gestão da conta.');
        }
    }

    private function urlGraph(string $ativo, string $recurso): string
    {
        $versao = self::variavel('EDUCACONNECT_GRAPH_VERSAO') ?: 'v27.0';
        if (!preg_match('/^v[0-9]+\.[0-9]+$/D', $versao)) {
            throw new RuntimeException('Versão Graph inválida.');
        }
        return "https://graph.facebook.com/$versao/$ativo/$recurso";
    }

    public function consultarNumeros(string $conta, string $token): array
    {
        if (!ctype_digit($conta) || $token === '' || preg_match('/[\r\n]/', $token)) {
            throw new RuntimeException('Confira o identificador da conta e o token.');
        }
        $url = $this->urlGraph($conta, 'phone_numbers') . '?fields=id,display_phone_number&limit=100';
        $http = curl_init($url);
        curl_setopt_array($http, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $corpo = curl_exec($http);
        $status = curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $resposta = is_string($corpo) ? json_decode($corpo, true) : null;
        if ($status !== 200 || !is_array($resposta['data'] ?? null)) {
            throw new RuntimeException('A Meta não confirmou a conta. Confira o token e as permissões.');
        }
        return array_column($resposta['data'], 'id');
    }
}
