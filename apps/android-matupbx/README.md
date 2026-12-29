# MatuPBX Android (nativo, Linphone SDK)

App Android nativo de ramal SIP para o PABX MatuPBX, usando o **Linphone SDK 5.5.48**
(`org.linphone:linphone-sdk-android`, via `download.linphone.org/maven_repository`).
UI mínima funcional: registrar ramal, ligar, atender e desligar — com o núcleo SIP
do Linphone (áudio, jitter buffer, PLC, roteamento de áudio do Android).

## Compilar

Pré-requisitos: JDK 17+ e Android SDK (platform 34 + build-tools 34).

```bash
export ANDROID_SDK_ROOT=$HOME/android-sdk
./gradlew assembleDebug
# APK: app/build/outputs/apk/debug/app-debug.apk
```

No ambiente de desenvolvimento deste projeto o toolchain está em `~/android-sdk`
e o Gradle em `~/opt/gradle-8.7` (o wrapper versionado dispensa o caminho).

## Configurar no app

| Campo | Valor |
|---|---|
| Servidor | IP/nome do MatuPBX na LAN ou tailnet (ex.: `192.168.0.10`, `100.64.0.10`, `matupbx.example.ts.net`) |
| Transporte | **UDP** (padrão hoje) — TCP/TLS exigem transporte correspondente no Asterisk (ainda não configurado; ver limitações) |
| Ramal / Senha | Credenciais SIP do ramal (segredos rotacionados vivem em `backups/segredos-matupbx-20261212.txt`, fora do git) |

Voicemail: ligue para `*500` no campo Destino.

## Limitações da v1 (proposital)

- **Primeiro plano apenas:** sem push (FCM) nem foreground service — com o app fechado,
  a chamada de entrada não toca. Para toque em background é preciso FCM + serviço
  em primeiro plano (fase 2) ou usar o PWA/webphone com o app aberto.
- **Sem WSS:** o TransportType do SDK 5.5 não tem WebSocket; para usar fora da
  LAN/tailnet é preciso um transporte TLS no Asterisk (ex.: `transport-tls` na 5061
  com o certificado de `configs/asterisk-modern/certs`) ou VPN (Tailscale).
- **Badge de voicemail:** a API 5.5 não expõe contador MWI ao listener; o badge
  visual existe no webphone/PWA (polling). No app, voicemail pelo `*500`.
- Senha SIP não é persistida (só servidor/ramal/transporte em SharedPreferences).

## Estrutura

- `MainActivity.java` — UI programática + ciclo de vida do `Core` (iteração via Handler a cada 20 ms)
- Listener do `Core` completo (68 callbacks) com tratamento de registro e estado de chamada
- `minSdk 26`, `targetSdk 34`, ABIs `arm64-v8a`/`armeabi-v7a`, ícone adaptativo com a logo MatuPBX
