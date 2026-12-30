$php = "C:\xampp\php\php.exe"
$base = "C:\xampp\htdocs\Mambo_system_sales_95"

$scriptFila = "$base\server\cron\processar_fila.php"
$scriptLicencas = "$base\server\cron\sincronizar_licencas.php"
$scriptComandos = "$base\server\cron\processar_comandos_central.php"
$scriptMetadados = "$base\server\cron\enfileirar_metadados.php"

$logFila = "$base\server\logs\sincronizacao_central.log"
$logLicencas = "$base\server\logs\sincronizacao_licencas.log"
$logComandos = "$base\server\logs\sincronizacao_comandos_central.log"
$logMetadados = "$base\server\logs\sincronizacao_metadados.log"

$marcadorLicencas = "$base\server\logs\ultima_tentativa_licencas.txt"
$marcadorMetadados = "$base\server\logs\ultima_tentativa_metadados.txt"

$erroGlobal = $false

# 1. Metadados: enfileirar a cada 15 minutos.
$executarMetadados = $true

if (Test-Path $marcadorMetadados) {
    try {
        $ultimaTentativa = [datetime]::Parse(
            (Get-Content $marcadorMetadados -Raw).Trim()
        )

        if (((Get-Date) - $ultimaTentativa).TotalMinutes -lt 15) {
            $executarMetadados = $false
        }
    }
    catch {
        $executarMetadados = $true
    }
}

if ($executarMetadados) {
    (Get-Date).ToString("o") |
        Set-Content -Path $marcadorMetadados -Encoding ASCII

    $inicioMetadados = Get-Date -Format "yyyy-MM-dd HH:mm:ss"

    $resultadoMetadados = & $php $scriptMetadados 2>&1
    $codigoMetadados = $LASTEXITCODE

    Add-Content -Path $logMetadados -Value "[$inicioMetadados]"
    Add-Content -Path $logMetadados -Value ($resultadoMetadados -join "`r`n")
    Add-Content -Path $logMetadados -Value "CODIGO_SAIDA: $codigoMetadados"
    Add-Content -Path $logMetadados -Value "----------------------------------------"

    if ($codigoMetadados -ne 0) {
        $erroGlobal = $true
    }
}

# 2. Fila: processar a cada minuto.
$resultadoFila = & $php $scriptFila 1 2>&1
$codigoFila = $LASTEXITCODE

$inicioFila = Get-Date -Format "yyyy-MM-dd HH:mm:ss"

Add-Content -Path $logFila -Value "[$inicioFila]"
Add-Content -Path $logFila -Value ($resultadoFila -join "`r`n")
Add-Content -Path $logFila -Value "CODIGO_SAIDA: $codigoFila"
Add-Content -Path $logFila -Value "----------------------------------------"

if ($codigoFila -ne 0) {
    $erroGlobal = $true
}

# 3. Comandos Central: consultar e processar a cada minuto.
$inicioComandos = Get-Date -Format "yyyy-MM-dd HH:mm:ss"

$resultadoComandos = & $php $scriptComandos 2>&1
$codigoComandos = $LASTEXITCODE

Add-Content -Path $logComandos -Value "[$inicioComandos]"
Add-Content -Path $logComandos -Value ($resultadoComandos -join "`r`n")
Add-Content -Path $logComandos -Value "CODIGO_SAIDA: $codigoComandos"
Add-Content -Path $logComandos -Value "----------------------------------------"

if ($codigoComandos -ne 0) {
    $erroGlobal = $true
}
# 4. Licencas: sincronizar a cada 15 minutos.
$executarLicencas = $true

if (Test-Path $marcadorLicencas) {
    try {
        $ultimaTentativa = [datetime]::Parse(
            (Get-Content $marcadorLicencas -Raw).Trim()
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
    (Get-Date).ToString("o") |
        Set-Content -Path $marcadorLicencas -Encoding ASCII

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