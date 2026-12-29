$php = "C:\xampp\php\php.exe"
$script = "C:\xampp\htdocs\Mambo_system_sales_95\server\cron\processar_fila.php"
$log = "C:\xampp\htdocs\Mambo_system_sales_95\server\logs\sincronizacao_central.log"

$inicio = Get-Date -Format "yyyy-MM-dd HH:mm:ss"

$resultado = & $php $script 10 2>&1

Add-Content -Path $log -Value "[$inicio]"

Add-Content -Path $log -Value ($resultado -join "`r`n")

Add-Content -Path $log -Value "----------------------------------------"
