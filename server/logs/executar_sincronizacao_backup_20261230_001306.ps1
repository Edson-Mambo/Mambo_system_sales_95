$php = "C:\xampp\php\php.exe"
$base = "C:\xampp\htdocs\Mambo_system_sales_95"
$scriptFila = "$base\server\cron\processar_fila.php"
$scriptLicencas = "$base\server\cron\sincronizar_licencas.php"

$logFila = "$base\server\logs\sincronizacao_central.log"
$logLicencas = "$base\server\logs\sincronizacao_licencas.log"
$marcador = "$base\server\logs\ultima_tentativa_licencas.txt"

$inicio = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
$erroGlobal = $false

# 1. Fila de dispositivos: execução a cada minuto.
$resultadoFila = & $php $scriptFila 10 2>&1
$codigoFila = $LASTEXITCODE

Add-Content -Path $logFila -Value "[$inicio]"
Add-Content -Path $logFila -Value ($resultadoFila -join "`r`n")
Add-Content -Path $logFila -Value "CODIGO_SAIDA: $codigoFila"
Add-Content -Path $logFila -Value "----------------------------------------"

if ($codigoFila -ne 0) {
    $erroGlobal = $true
}

# 2. Licenças: execução a cada 15 minutos.
$executarLicencas = $true

if (Test-Path $marcador) {
    try {
        $ultimaTentativa = [datetime]::Parse(
            (Get-Content $marcador -Raw).Trim()
        )

        if (((Get-Date) - $ultimaTentativa).TotalMinutes -lt 15) {
            $executarLicencas = $false
        }
    }
    catch {
        $executarLicencas = $true
    }
}

if ($executarLicencas) {
    # Registar tentativa antes do pedido à Central.
    (Get-Date).ToString("o") |
        Set-Content -Path $marcador -Encoding ASCII

    $inicioLicencas = Get-Date -Format "yyyy-MM-dd HH:mm:ss"

    $resultadoLicencas = & $php $scriptLicencas 2>&1
    $codigoLicencas = $LASTEXITCODE

    Add-Content -Path $logLicencas -Value "[$inicioLicencas]"
    Add-Content -Path $logLicencas -Value ($resultadoLicencas -join "`r`n")
    Add-Content -Path $logLicencas -Value "CODIGO_SAIDA: $codigoLicencas"
    Add-Content -Path $logLicencas -Value "----------------------------------------"

    if ($codigoLicencas -ne 0) {
        $erroGlobal = $true
    }
}

if ($erroGlobal) {
    exit 1
}

exit 0