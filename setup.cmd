@echo off
rem Border-PM5 setup for Windows: installs everything needed and starts a test server with the plugin.
rem Double-click this file, or run it from a terminal. "setup.cmd -Help" lists the options.
setlocal
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup.ps1" %*
set STATUS=%ERRORLEVEL%
rem keep the window open to show what went wrong (except in CI)
if not "%STATUS%"=="0" if not defined CI pause
exit /b %STATUS%
