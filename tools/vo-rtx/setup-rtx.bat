@echo off
rem Pasang mesin Voice Over RTX untuk CMS (sekali per komputer). Lihat README.md di folder ini.
title Pasang mesin Voice Over RTX
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup-rtx.ps1" %*
