$ErrorActionPreference = 'Stop'
function New-StoreSecret([int] $length) {
    $data = New-Object byte[] $length
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($data) } finally { $rng.Dispose() }
    return [Convert]::ToBase64String($data)
}
Push-Location $PSScriptRoot
try {
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
        throw 'Instala e inicia Docker Desktop antes de abrir la tienda.'
    }
    docker info --format '{{.ServerVersion}}'
    if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop debe estar iniciado con contenedores Linux.' }
    if (-not (Test-Path -LiteralPath .env)) {
        $config = Get-Content -Raw -LiteralPath .env.example
        $config = $config -replace '(?m)^APP_KEY=\s*$', ('APP_KEY=base64:' + (New-StoreSecret 32))
        $config = $config -replace '(?m)^DB_PASSWORD=\s*$', ('DB_PASSWORD=' + (New-StoreSecret 24))
        $config = $config -replace '(?m)^MYSQL_ROOT_PASSWORD=\s*$', ('MYSQL_ROOT_PASSWORD=' + (New-StoreSecret 24))
        Set-Content -LiteralPath .env -Value $config -Encoding ascii
    }
    docker compose up --build -d --wait
    if ($LASTEXITCODE -ne 0) { throw 'Error al iniciar. Revisa docker compose logs.' }
    Write-Host 'Tienda iniciada. Consulta la URL local y el comando para crear tu usuario en README.md.'
} finally {
    Pop-Location
}
