<#
  Pasang mesin Voice Over RTX (OmniVoice di GPU NVIDIA) untuk CMS ini. Cukup sekali per komputer.

  Yang dilakukan:
    1. cek GPU NVIDIA + ruang disk
    2. siapkan uv (pengelola Python) bila belum ada
    3. buat lingkungan Python 3.11 + paket di requirements.txt (PyTorch CUDA, OmniVoice, dll.)
    4. pasang suara narator (rekaman .wav/.mp3 yang dikirim pemilik proyek, TIDAK ada di repo GitHub)
    5. tulis data\vo-rtx\config.json (jalur Python + model) untuk CMS
    6. uji: unduh model (sekitar 4 GB) lalu buat satu klip contoh

  Pakai:  klik dua kali setup-rtx.bat,  atau
          powershell -ExecutionPolicy Bypass -File tools\vo-rtx\setup-rtx.ps1 [-InstallDir "D:\AI Support\vo-rtx"] [-Voice "C:\...\suara-narator.wav"]
#>
param(
    [string]$InstallDir = '',
    [string]$Voice = ''
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch {}

function Write-Step([string]$text) { Write-Host ''; Write-Host "== $text" -ForegroundColor Cyan }
function Write-Ok([string]$text) { Write-Host "   $text" -ForegroundColor Green }
function Write-Note([string]$text) { Write-Host "   $text" -ForegroundColor Gray }
function Stop-Setup([string]$text) { Write-Host ''; Write-Host "GAGAL: $text" -ForegroundColor Red; Write-Host ''; Read-Host 'Tekan Enter untuk menutup'; exit 1 }
function Invoke-Checked([string]$what, [scriptblock]$block) {
    & $block
    if ($LASTEXITCODE -ne 0) { Stop-Setup "$what (kode $LASTEXITCODE). Lihat pesan di atas." }
}

$cms = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$data = Join-Path $cms 'data\vo-rtx'
$worker = Join-Path $PSScriptRoot 'vo_rtx_worker.py'
$requirements = Join-Path $PSScriptRoot 'requirements.txt'
New-Item -ItemType Directory -Force -Path $data | Out-Null

Write-Host 'Pasang mesin Voice Over RTX untuk CMS' -ForegroundColor White
Write-Note "CMS: $cms"

# 1. GPU ---------------------------------------------------------------
Write-Step '1/6 Memeriksa GPU NVIDIA'
$smi = Get-Command nvidia-smi -ErrorAction SilentlyContinue
if (-not $smi) { Stop-Setup 'GPU NVIDIA atau drivernya tidak ditemukan (nvidia-smi tidak ada). Mesin RTX butuh kartu grafis NVIDIA. Tanpa itu, pakai tombol ElevenLabs VO.' }
$gpuLine = (& nvidia-smi --query-gpu=name,memory.total --format=csv,noheader,nounits | Select-Object -First 1)
$gpuName = ($gpuLine -split ',')[0].Trim()
$gpuMb = [int](($gpuLine -split ',')[1].Trim())
Write-Ok "$gpuName, $([math]::Round($gpuMb / 1024, 1)) GB VRAM"
if ($gpuMb -lt 3800) { Stop-Setup 'VRAM kurang dari 4 GB; OmniVoice tidak muat.' }

# 2. folder pemasangan + uv ------------------------------------------------
Write-Step '2/6 Menyiapkan folder dan uv'
if (-not $InstallDir) {
    if (Test-Path 'D:\') { $InstallDir = 'D:\AI Support\vo-rtx' } else { $InstallDir = Join-Path $env:LOCALAPPDATA 'vo-rtx' }
}
New-Item -ItemType Directory -Force -Path $InstallDir | Out-Null
$InstallDir = (Resolve-Path $InstallDir).Path
$drive = Get-PSDrive -Name $InstallDir.Substring(0, 1) -ErrorAction SilentlyContinue
if ($drive -and $drive.Free -lt 9GB) { Write-Host "   Peringatan: ruang kosong di $($drive.Name): hanya $([math]::Round($drive.Free / 1GB, 1)) GB; butuh sekitar 9 GB." -ForegroundColor Yellow }
Write-Ok "Folder: $InstallDir"
$env:UV_CACHE_DIR = Join-Path $InstallDir 'uv-cache'
$env:UV_PYTHON_INSTALL_DIR = Join-Path $InstallDir 'python'
$env:HF_HOME = Join-Path $InstallDir 'huggingface'
$env:HF_HUB_OFFLINE = '0'
$uv = Get-Command uv -ErrorAction SilentlyContinue
if (-not $uv) {
    Write-Note 'uv belum terpasang. uv dipakai untuk memasang Python 3.11 dan paketnya tanpa mengganggu Python lain.'
    $answer = Read-Host '   Pasang uv sekarang dari astral.sh (resmi)? [Y/n]'
    if ($answer -match '^[nN]') { Stop-Setup 'uv dibutuhkan. Pasang manual: winget install --id astral-sh.uv -e, lalu jalankan ulang.' }
    Invoke-Checked 'Pemasangan uv gagal' { powershell -NoProfile -ExecutionPolicy Bypass -Command "irm https://astral.sh/uv/install.ps1 | iex" }
    $env:Path = (Join-Path $env:USERPROFILE '.local\bin') + ';' + $env:Path
    $uv = Get-Command uv -ErrorAction SilentlyContinue
    if (-not $uv) { Stop-Setup 'uv terpasang tetapi belum terbaca. Tutup jendela ini lalu jalankan setup lagi.' }
}
Write-Ok ((& uv --version) -join ' ')

# 3. lingkungan Python -------------------------------------------------
Write-Step '3/6 Memasang Python 3.11 + PyTorch CUDA + OmniVoice (sekitar 3 GB unduhan, bisa 10-30 menit)'
$venv = Join-Path $InstallDir 'venv'
$python = Join-Path $venv 'Scripts\python.exe'
if (-not (Test-Path $python)) { Invoke-Checked 'Membuat lingkungan Python gagal' { uv venv --python 3.11 $venv } }
Invoke-Checked 'Pemasangan paket gagal' { uv pip install --python $python --extra-index-url https://download.pytorch.org/whl/cu128 --index-strategy unsafe-best-match -r $requirements }
Write-Ok "Python: $python"

# 4. suara narator -----------------------------------------------------
Write-Step '4/6 Suara narator'
$voiceWav = Join-Path $data 'suara-narator.wav'
$voiceTxt = Join-Path $data 'suara-narator.txt'
# config ditulis lebih dulu supaya worker tahu letak model (dipakai juga saat menyiapkan suara)
$config = @{}
$configPath = Join-Path $data 'config.json'
if (Test-Path $configPath) { try { (Get-Content $configPath -Raw | ConvertFrom-Json).PSObject.Properties | ForEach-Object { $config[$_.Name] = $_.Value } } catch {} }
$config['python'] = $python -replace '\\', '/'
$config['hf_home'] = $env:HF_HOME -replace '\\', '/'
$config['installed'] = (Get-Date).ToString('s')
$config['gpu'] = $gpuName
[System.IO.File]::WriteAllText($configPath, ($config | ConvertTo-Json), (New-Object System.Text.UTF8Encoding($false)))

if ((Test-Path $voiceWav) -and (Test-Path $voiceTxt) -and -not $Voice) {
    Write-Ok 'Sudah ada (data\vo-rtx\suara-narator.wav). Lewati.'
} else {
    if (-not $Voice) {
        Write-Note 'Rekaman suara narator TIDAK ada di repo GitHub (repo publik). Minta file suara-narator.wav + suara-narator.txt'
        Write-Note 'dari pemilik proyek, atau rekaman narator .wav/.mp3 lain (10-30 detik, jernih, tanpa musik).'
        $Voice = (Read-Host '   Seret file rekamannya ke jendela ini lalu tekan Enter').Trim().Trim('"')
    }
    if (-not $Voice -or -not (Test-Path $Voice)) { Stop-Setup "File suara tidak ditemukan: $Voice" }
    Invoke-Checked 'Menyiapkan suara narator gagal' { & $python $worker $data --prepare-voice $Voice }
}

# 5. config ------------------------------------------------------------
Write-Step '5/6 Menulis pengaturan CMS'
Write-Ok "data\vo-rtx\config.json  (python + model di $($env:HF_HOME))"

# 6. uji ---------------------------------------------------------------
Write-Step '6/6 Uji: unduh model (sekitar 4 GB sekali saja) lalu buat satu klip contoh'
Invoke-Checked 'Uji mesin RTX gagal' { & $python $worker $data --selftest }

Write-Host ''
Write-Host 'Selesai. Mesin RTX siap: buka CMS > tab Voice Over, tombol RTX sudah aktif (muat ulang halamannya).' -ForegroundColor Green
Write-Host "Contoh hasil: $(Join-Path $data 'selftest.mp3')" -ForegroundColor Gray
Write-Host ''
Read-Host 'Tekan Enter untuk menutup'
