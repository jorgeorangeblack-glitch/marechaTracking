<?php
// Inicializa a sessão para armazenar dados entre requisições
session_start();

// Configurações de cabeçalho para JSON
header('Content-Type: application/json; charset=utf-8');

// Verifica se a requisição é do tipo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 405, 'message' => 'Método não permitido. Utilize POST.']);
    exit;
}

// Recupera os parâmetros enviados via POST
$cpf = $_POST['cpf'] ?? '';
$cep = $_POST['cep'] ?? '';

// Capturar parâmetros UTM da requisição original
$utmParams = [];
foreach ($_POST as $key => $value) {
    if (strpos($key, 'utm_') === 0 || in_array($key, ['xcod', 'sck', 'utm_id'])) {
        $utmParams[$key] = $value;
    }
}

// Log para debug
error_log("Parâmetros UTM recebidos: " . json_encode($utmParams));
error_log("Todos os parâmetros POST recebidos: " . json_encode($_POST));

// Valida os parâmetros recebidos
if (empty($cpf)) {
    http_response_code(400);
    echo json_encode(['status' => 400, 'message' => 'CPF é obrigatório.']);
    exit;
}

if (empty($cep)) {
    http_response_code(400);
    echo json_encode(['status' => 400, 'message' => 'CEP é obrigatório.']);
    exit;
}

// Consulta a API de CPF
function consultarCPF($cpf) {
    $url = "https://searchapi.dnnl.live/consulta?token_api=ryn&cpf={$cpf}";
    
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    
    if ($httpCode !== 200) {
        return ['status' => $httpCode, 'message' => 'Erro ao consultar a API de CPF'];
    }
    
    if (curl_errno($curl)) {
        return ['status' => 500, 'message' => 'Erro na conexão com a API de CPF: ' . curl_error($curl)];
    }
    
    curl_close($curl);
    
    // Decodifica o JSON recebido
    $data = json_decode($response, true);
    
    if (!$data || isset($data['status']) && $data['status'] !== 200) {
        return ['status' => 400, 'message' => 'CPF não encontrado ou inválido.'];
    }
    
    return $data;
}

// Consulta a API de CEP
function consultarCEP($cep) {
    $url = "https://viacep.com.br/ws/{$cep}/json/";
    
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    
    if ($httpCode !== 200) {
        return ['status' => $httpCode, 'message' => 'Erro ao consultar a API de CEP'];
    }
    
    if (curl_errno($curl)) {
        return ['status' => 500, 'message' => 'Erro na conexão com a API de CEP: ' . curl_error($curl)];
    }
    
    curl_close($curl);
    
    // Decodifica o JSON recebido
    $data = json_decode($response, true);
    
    if (!$data || isset($data['erro'])) {
        return ['status' => 400, 'message' => 'CEP não encontrado ou inválido.'];
    }
    
    return $data;
}

// Realiza as consultas
$resultadoCPF = consultarCPF($cpf);
$resultadoCEP = consultarCEP($cep);

// Verifica se houve erro em alguma das consultas
if (isset($resultadoCPF['message']) && !isset($resultadoCPF['dados'])) {
    echo json_encode($resultadoCPF);
    exit;
}

if (isset($resultadoCEP['message'])) {
    echo json_encode($resultadoCEP);
    exit;
}

// Se chegamos aqui, tudo está ok
// Armazena os dados na sessão para uso futuro, se necessário
$_SESSION['dados_cpf'] = $resultadoCPF;
$_SESSION['dados_cep'] = $resultadoCEP;
$_SESSION['utm_params'] = $utmParams;

// Define prazo como 15 dias a partir de hoje
$prazo = date('d/m/Y', strtotime('+1 days'));

// Extrair dados da resposta da API de CPF
$nome = '';
$cpfFormatado = '';

if (isset($resultadoCPF['dados']) && is_array($resultadoCPF['dados']) && count($resultadoCPF['dados']) > 0) {
    $nome = $resultadoCPF['dados'][0]['NOME'] ?? '';
    $cpfFormatado = $resultadoCPF['dados'][0]['CPF'] ?? $cpf;
}

// Extrair dados da resposta da API de CEP
$logradouro = $resultadoCEP['logradouro'] ?? '';
$bairro = $resultadoCEP['bairro'] ?? '';
$localidade = $resultadoCEP['localidade'] ?? '';
$uf = $resultadoCEP['uf'] ?? '';
$estado = $resultadoCEP['estado'] ?? $uf;

// Construir a URL com os parâmetros
$parametros = http_build_query([
    'nome' => $nome,
    'cpf' => $cpfFormatado,
    'logradouro' => $logradouro,
    'bairro' => $bairro,
    'localidade' => $localidade,
    'estado' => $estado,
    'prazo' => $prazo,
    // Adiciona valor padrão para pagamento (59,90)
    'value' => 5990
]);

// Adicionar parâmetros UTM se existirem
$parametrosCompletos = $parametros;
if (!empty($utmParams)) {
    $parametrosUtm = http_build_query($utmParams);
    $parametrosCompletos .= '&' . $parametrosUtm;
}

// Log dos parâmetros
error_log("[Backend] 🔄 Redirecionando com parâmetros: " . $parametrosCompletos);

// Redirecionar para index2.html com os parâmetros
header("Location: index2.html?{$parametrosCompletos}");
exit;
?> 