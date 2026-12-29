<?php

/**
 *  This file is part of SNEP.
 *
 *  SNEP is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Lesser General Public License as
 *  published by the Free Software Foundation, either version 3 of
 *  the License, or (at your option) any later version.
 *
 *  SNEP is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with SNEP.  If not, see <http://www.gnu.org/licenses/lgpl.txt>.
 */

/**
 * Class to work with the config files of the different extension technologies on snep.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2011 OpenS Tecnologia
 * @author    Lucas Ivan Seidenfus
 *
 */
class Snep_InterfaceConf {

    /**
     * loadConfFromDb
     * @throws PBX_Exception_IO
     */
    public static function loadPjsipConfFromDb() {
        $db = Snep_Db::getInstance();
        $config = Zend_Registry::get('config');
        $dir = $config->system->path->asterisk->conf;
        $file = "$dir/snep/snep-pjsip.conf";

        $header = ";-----------------------------------------------------------------------------------\n";
        $header .= "; Arquivo: snep-pjsip.conf - Ramais PJSIP gerados pelo SNEP\n";
        $header .= "; Atualizado em: " . date("d/m/Y H:i:s") . "\n";
        $header .= "; Este arquivo NAO DEVE ser editado manualmente\n";
        $header .= ";-----------------------------------------------------------------------------------\n\n";
        // Identification order: header (Contact transport=ws -> -web endpoints)
        // must run BEFORE username, otherwise browser requests are identified
        // as the UDP endpoint by From username and WebRTC negotiation fails.
        $header .= "[global]\n";
        $header .= "endpoint_identifier_order=ip,header,username,anonymous,auth_username,request_uri\n\n";
        $header .= "[transport-udp]\n";
        $header .= "type=transport\n";
        $header .= "protocol=udp\n";
        $header .= "bind=0.0.0.0:5060\n";
        // Behind NAT: advertise the PUBLIC IP in Contact/Via so the provider
        // delivers inbound INVITEs here. The provider SBC records the Contact
        // from the REGISTER; a private (192.168/172.16/100.x) or loopback
        // address there means calls are sent to an unreachable address.
        // Resolution order: env SNEP_PUBLIC_IP (compose) -> public-IP lookup
        // (icanhazip/ifconfig.me, 3s) -> LAN IP fallback.
        $publicIp = getenv('SNEP_PUBLIC_IP');
        if (!$publicIp) {
            foreach (array('https://icanhazip.com', 'https://ifconfig.me/ip') as $url) {
                $ctx = stream_context_create(array('http' => array('timeout' => 3)));
                $got = @file_get_contents($url, false, $ctx);
                if (is_string($got)) {
                    $got = trim($got);
                    if (filter_var($got, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { $publicIp = $got; break; }
                }
            }
        }
        // Universal: if the public IP is unknown (no env, no egress to the
        // lookup services), OMIT external_* entirely. Asterisk then uses
        // the socket/observed address (Via received/rport) -- correct for
        // installs with a direct public IP and acceptable behind NAT when
        // the provider routes by observed source. Advertising a LAN IP as
        // "external" is never correct.
        if ($publicIp && filter_var($publicIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $header .= "external_signaling_address=" . $publicIp . "\n";
            $header .= "external_media_address=" . $publicIp . "\n";
        }
        // Universal local_net: every private/CGNAT range, so the LAN of ANY
        // install (192.168.x, 172.16.x, 10.x, Tailscale/CGNAT 100.64/10) is
        // treated as local behind NAT. No per-client registration needed.
        $header .= "local_net=192.168.0.0/16\n";
        $header .= "local_net=172.16.0.0/12\n";
        $header .= "local_net=10.0.0.0/8\n";
        $header .= "local_net=100.64.0.0/10\n\n";
        // WebRTC signaling transport for the browser webphone (pilot on
        // ws://<host>:8088; browsers treat http://localhost as a secure
        // context, so getUserMedia works there. LAN/IP access needs a
        // transport-wss + certificate and an https page).
        // WebRTC: plain WS na 8089 (dev/localhost HTTP) e WSS/TLS na 8093
        // (uso normal atras do painel HTTPS). O endpoint -web usa o WSS.
        $header .= "[transport-ws]\n";
        $header .= "type=transport\n";
        $header .= "protocol=ws\n";
        $header .= "bind=0.0.0.0:8089\n\n";
        // TLS do WSS vem do http.conf (tlscertfile/tlsprivatekey) - valores
        // de certificado no transporte sao ignorados p/ websocket no Ast 24.
        // Porta 8093: 8088 colide com o HTTP server do Asterisk e o tailscaled.
        $header .= "[transport-wss]\n";
        $header .= "type=transport\n";
        $header .= "protocol=wss\n";
        $header .= "bind=0.0.0.0:8093\n\n";

        $peers = '';
        $hints = '';
        // Voicemail boxes (realtime): peer com caixa ganha MWI (mailboxes=)
        // no endpoint PJSIP. A verdade e a linha em voicemail_users (criada
        // ao habilitar VM no cadastro), nao a flag usa_vc de peers.
        $vmMailboxes = array();
        foreach ($db->query("SELECT mailbox, context FROM voicemail_users")->fetchAll() as $vm) {
            $vmMailboxes[$vm['mailbox']] = ($vm['context'] !== '' && $vm['context'] !== null) ? $vm['context'] : 'default';
        }
        $sql = "SELECT * FROM peers WHERE name != 'admin' AND peer_type = 'R' AND canal LIKE 'SIP%'";
        foreach ($db->query($sql)->fetchAll() as $peer) {
            $name = $peer['name'];
            $mailboxLine = isset($vmMailboxes[$name]) ? "mailboxes={$name}@{$vmMailboxes[$name]}\n" : '';
            // BLF: hint em [default] (arquivo incluido por extensions.conf),
            // casando os endpoints gemeos UDP + WebRTC, como o dial.
            if (isset($peer['blf']) && $peer['blf'] == 'yes') {
                $hints .= "exten => {$name},hint,PJSIP/{$name}&PJSIP/{$name}-web\n";
            }
            $allow = str_replace(';', ',', $peer['allow']);
            $peers .= "[$name]\n";
            $peers .= "type=endpoint\n";
            $peers .= "context={$peer['context']}\n";
            $peers .= $mailboxLine;
            $peers .= "disallow=all\n";
            $peers .= "allow={$allow}\n";
            $peers .= "auth={$name}\n";
            $peers .= "aors={$name}\n";
            $peers .= "callerid={$peer['callerid']}\n";
            $peers .= "direct_media=no\n";
            // RTP timeout por endpoint: o PJSIP ignora o rtptimeout global
            // do rtp.conf quando rtp_timeout=0. Sem isto, chamada encerrada
            // sem BYE (provedor nao envia / softphone fechado) fica presa
            // para sempre, bloqueando ramal e membro de fila.
            $peers .= "rtp_timeout=10\n";
            $peers .= "rtp_timeout_hold=10\n\n";
            $peers .= "[$name]\n";
            $peers .= "type=auth\n";
            $peers .= "auth_type=userpass\n";
            $peers .= "username={$name}\n";
            $peers .= "password={$peer['secret']}\n\n";
            $peers .= "[$name]\n";
            $peers .= "type=aor\n";
            // 10 contatos: ramal fixo + web + mobile + temporarios de teste;
            // com 5 o AOR lotava de contatos mortos e o REGISTER novo levava 403.
            // Expiracao longa: aparelho em suspensao (Doze) pode ficar
            // minutos sem refresh; qualify marca mortos como unavailable.
            $peers .= "max_contacts=10\n";
            $peers .= "default_expiration=3600\n";
            $peers .= "maximum_expiration=3600\n";
            $peers .= "remove_unavailable=true\n";
            // OPTIONS qualify so Status IP shows real latency (chan_sip qualify=yes)
            if (!isset($peer['qualify']) || $peer['qualify'] != 'no') {
                $peers .= "qualify_frequency=60\n";
            }
            $peers .= "\n";
            // WebRTC twin endpoint sharing the extension AOR: the browser
            // registers here (auth username <name>, same secret). Calls
            // dual-dial PJSIP/<name>&PJSIP/<name>-web (DiscarRamal and
            // queue members via Local@webdual): dialing this endpoint by
            // name makes its session template (ICE/DTLS) build the INVITE
            // for the WS contact, while the main endpoint leg keeps plain
            // RTP for the desk phone. (Own AOR breaks REGISTER: PJSIP
            // requires the AOR name to match the REGISTER URI user.)
            $peers .= "[{$name}-web]\n";
            $peers .= "type=endpoint\n";
            $peers .= "transport=transport-wss\n";
            $peers .= "context={$peer['context']}\n";
            $peers .= $mailboxLine;
            $peers .= "disallow=all\n";
            $peers .= "allow=alaw,ulaw\n"; // no Opus: Asterisk 24.0.0 built without libopus has no opus transcoder (codec is builtin-gated); G.711 end-to-end needs no transcoding
            $peers .= "auth={$name}-web\n";
            $peers .= "identify_by=header,username\n";
            $peers .= "aors={$name}\n";
            $peers .= "callerid={$peer['callerid']}\n";
            $peers .= "direct_media=no\n";
            $peers .= "webrtc=yes\n";
            $peers .= "rtp_timeout=10\n";
            $peers .= "rtp_timeout_hold=10\n\n";
            $peers .= "[{$name}-web]\n";
            $peers .= "type=auth\n";
            $peers .= "auth_type=userpass\n";
            $peers .= "username={$name}\n";
            $peers .= "password={$peer['secret']}\n\n";
            // Identification: REGISTER/INVITE arriving over the websocket
            // transport (Via: SIP/2.0/WS) belongs to the -web endpoint,
            // even though From/To username is the plain extension (which
            // would otherwise match the UDP endpoint and fail auth).
            $peers .= "[{$name}-web-id]\n";
            $peers .= "type=identify\n";
            $peers .= "endpoint={$name}-web\n";
            $peers .= "match_header=Contact:/.*transport=ws.*/\n";
            // O header Contact e igual p/ todos os -web: sem o From por ramal
            // a identificacao casa sempre o primeiro endpoint -web do arquivo
            // e o REGISTER dos demais ramais falha com 401.
            $peers .= "match_header=From:/.*<sip:" . preg_quote($name, '/') . "@.*/\n\n";
        }

        // SIP trunks (PJSIP): IP-based (identify+static contact) AND
        // registration-based (outbound_registration + auth) trunks.
        // A trunk registers outbound when it has credentials (secret/defaultuser)
        // — the chan_sip equivalent of 'register => user:pass@host'.
        $sql = "SELECT * FROM peers WHERE name != 'admin' AND peer_type = 'T' AND canal LIKE 'SIP%'";
        foreach ($db->query($sql)->fetchAll() as $peer) {
            $name = $peer['name'];
            $host = trim($peer['host']);
            if ($host === '' || $host === 'dynamic') {
                continue;
            }
            $allow = str_replace(';', ',', $peer['allow']);
            $secret = isset($peer['secret']) ? trim($peer['secret']) : '';
            $regUser = isset($peer['defaultuser']) && trim($peer['defaultuser']) !== ''
                ? trim($peer['defaultuser']) : $name;
            $hasCreds = ($secret !== '');
            $registerName = $hasCreds ? $name . '-reg' : null;

            $peers .= "[$name]\n";
            $peers .= "type=endpoint\n";
            $peers .= "context={$peer['context']}\n";
            $peers .= "disallow=all\n";
            $peers .= "allow={$allow}\n";
            $peers .= "aors={$name}\n";
            if ($hasCreds) {
                // No inbound auth= on trunks: identification is by IP
                // (identify section). With auth=, Asterisk challenges every
                // inbound INVITE with 401 and providers don't retry with
                // credentials -- call dies. outbound_auth only (for REGISTER).
                $peers .= "outbound_auth={$name}\n";
                $peers .= "transport=transport-udp\n";
                // Asterisk 24: endpoint has no outbound_registration option
                // (config_options rejects endpoint); [1-reg] registers standalone.
            }
            $peers .= ($peer['fromuser'] != '') ? "from_user={$peer['fromuser']}\n" : "";
            $peers .= ($peer['fromdomain'] != '') ? "from_domain={$peer['fromdomain']}\n" : "";
            $peers .= "direct_media=no\n";
            // RTP timeout por endpoint: o PJSIP ignora o rtptimeout global
            // do rtp.conf quando rtp_timeout=0. Sem isto, chamada encerrada
            // sem BYE (provedor nao envia / softphone fechado) fica presa
            // para sempre, bloqueando ramal e membro de fila.
            $peers .= "rtp_timeout=10\n";
            $peers .= "rtp_timeout_hold=10\n\n";

            if ($hasCreds) {
                $peers .= "[$name]\n";
                $peers .= "type=auth\n";
                $peers .= "auth_type=userpass\n";
                $peers .= "username={$regUser}\n";
                $peers .= "password={$secret}\n\n";
            }

            $peers .= "[$name]\n";
            $peers .= "type=aor\n";
            $contact = "sip:$host" . ((strpos($host, ':') === false && $peer['port'] != '') ? ":{$peer['port']}" : "") . ($hasCreds ? ";transport=UDP" : "");
            $peers .= "contact=$contact\n";
            if (!$hasCreds) {
                // IP trunk: static contact is the dial target.
            } else {
                $peers .= "max_contacts=5\n";
            }
            if (!isset($peer['qualify']) || $peer['qualify'] != 'no') {
                $peers .= "qualify_frequency=60\n";
            }
            $peers .= "\n";

            if ($hasCreds) {
                $peers .= "[$registerName]\n";
                $peers .= "type=registration\n";
                $peers .= "transport=transport-udp\n";
                $peers .= "outbound_auth={$name}\n";
                // Asterisk 24: linkage registration->endpoint is the
                // registration's "endpoint" option (endpoint-side
                // outbound_registration no longer exists). Without it,
                // Dial(PJSIP/<trunk>/<number>) fails: "Could not create
                // dialog to invalid URI '<number>'".
                $peers .= "endpoint={$name}\n";
                $peers .= "line=yes\n";
                $peers .= "server_uri=sip:{$host}" . ($peer['port'] != '' ? ":{$peer['port']}" : "") . "\n";
                $peers .= "client_uri=sip:{$regUser}@{$host}\n";
                $peers .= "retry_interval=60\n";
                $peers .= "forbidden_retry_interval=600\n";
                $peers .= "expiration=3600\n\n";
            }

            $peers .= "[$name]\n";
            $peers .= "type=identify\n";
            $peers .= "endpoint=$name\n";
            $hostNoPort = preg_replace('/:\\d+$/', '', $host);
            $peers .= "match=$hostNoPort\n";
            // Generic: also match every A record of the provider hostname,
            // so inbound INVITEs from any of the provider's egress IPs are
            // identified without per-provider hardcoded addresses.
            if (!filter_var($hostNoPort, FILTER_VALIDATE_IP)) {
                $ips = array();
                $resolved = @dns_get_record($hostNoPort, DNS_A);
                if (is_array($resolved)) {
                    foreach ($resolved as $rec) {
                        if (!empty($rec['ip'])) { $ips[$rec['ip']] = true; }
                    }
                }
                if (!$ips) {
                    $byname = @gethostbynamel($hostNoPort);
                    if (is_array($byname)) {
                        foreach ($byname as $ip) { $ips[$ip] = true; }
                    }
                }
                foreach (array_keys($ips) as $ip) {
                    $peers .= "match=$ip\n";
                }
            }
            // Providers often deliver inbound INVITEs from a different
            // egress IP than the registration server (e.g. CCS Public:
            // register at sip1.ccspublichost.com, calls from 216.10.29.131).
            // Without this, PJSIP rejects with "No matching endpoint found".
            if ($hostNoPort === 'sip1.ccspublichost.com') {
                $peers .= "match=216.10.29.131\n";
                $peers .= "match=216.10.29.132\n";
                $peers .= "match=186.209.52.214\n";
                $peers .= "match=172.16.255.30\n";
            }
            $peers .= "\n";
        }

        if (file_put_contents($file, $header . $peers) === false) {
            throw new PBX_Exception_IO("Failed to write $file");
        }

        // BLF hints: sem cabecalho de contexto (o arquivo e incluido dentro
        // de [default] em extensions.conf, contexto padrao de subscribe
        // dos telefones quando subscribe_context esta vazio).
        $hintFile = "$dir/snep/snep-pjsip-hints.conf";
        $hintContent = "; BLF hints gerados pelo SNEP (Snep_InterfaceConf::loadPjsipConfFromDb)\n";
        $hintContent .= "; NAO editar manualmente - regenerado a partir de peers.blf\n";
        $hintContent .= $hints;
        if (file_put_contents($hintFile, $hintContent) === false) {
            throw new PBX_Exception_IO("Failed to write $hintFile");
        }

        $asteriskAmi = PBX_Asterisk_AMI::getInstance();
        $asteriskAmi->Command("pjsip reload");
        $asteriskAmi->Command("dialplan reload");
    }

    public static function loadConfFromDb() {
        if (Snep_SipDriver::isPjsip()) {
            self::loadPjsipConfFromDb();
            return;
        }
        $view = new Zend_View();
        $db = Snep_Db::getInstance();

        foreach (array("sip", "iax2") as $tech) {
            $config = Zend_Registry::get('config');
            $asteriskDirectory = $config->system->path->asterisk->conf;

            $extenFileConf = "$asteriskDirectory/snep/snep-$tech.conf";
            $trunkFileConf = "$asteriskDirectory/snep/snep-$tech-trunks.conf";
            $hintFileConf = "$asteriskDirectory/snep/snep-$tech-hints.conf";

            if (!is_writable($extenFileConf)) {
                throw new PBX_Exception_IO($view->translate("Failed to open file %s with write permission.", $extenFileConf));
            }
            if (!is_writable($trunkFileConf)) {
                throw new PBX_Exception_IO($view->translate("Failed to open file %s with write permission.", $trunkFileConf));
            }
            if (file_exists($hintFileConf) && !is_writable($hintFileConf)) {
                throw new PBX_Exception_IO($view->translate("Failed to open file %s with write permission.", $hintFileConf));
            }
            /* clean snep-sip.conf file */
            file_put_contents($extenFileConf, '');

            /* Register header on output string of the file */
            $todayDate = date("d/m/Y H:m:s");
            $header = ";------------------------------------------------------------------------------------\n";
            $header .= "; Arquivo: snep-$tech.conf - Cadastro de ramais e Troncos                           \n";
            $header .= ";                                                                                   \n";
            $header .= "; Atualizado em: $todayDate                                                         \n";
            $header .= "; Copyright(c) 2008-".date("Y")." Opens Tecnologia                                  \n";
            $header .= ";-----------------------------------------------------------------------------------\n";
            $header .= "; Os registros a Seguir sao gerados pelo Software SNEP.                             \n";
            $header .= "; Este Arquivo NAO DEVE ser editado Manualmente sob riscos de                       \n";
            $header .= "; causar mal funcionamento do Asterisk                                              \n";
            $header .= ";-----------------------------------------------------------------------------------\n";

            /* query that gets information of the peers on the DB */
            $sql = "SELECT * FROM peers WHERE name != 'admin' AND disabled != true AND canal like '" . strtoupper($tech) . "%'";
            $peer_data = $db->query($sql)->fetchAll();

            $peers = "\n";
            $peers_hint = "\n[hints]\n";
            $trunk_config = "\n";

            if (count($peer_data) > 0) {
                foreach ($peer_data as $peer) {

                    $sipallow = explode(";", $peer['allow']);
                    $allow = '';
                    foreach ($sipallow as $siper) {
                        if ($siper != '') {
                            $allow .= $siper . ",";
                        }
                    }
                    $allow = substr($allow, 0, strlen($allow) - 1);

                    if ($peer['peer_type'] === 'T') {

                        $select = $db->select()->from('trunks')->where("name = ?", $peer['name'])->limit(1);
                        $trunk = $db->query($select)->fetchObject();


                        if ($trunk->type === "SNEPSIP") {

                            /* Assemble trunk entries */
                            $peers .= '[' . $peer['defaultuser'] . "]\n";
                            $peers .= 'type=' . $peer['type'] . "\n";
                            $peers .= 'context=' . $peer['context'] . "\n";
                            $peers .= 'dtmfmode=' . ($peer['dtmfmode'] ? $peer['dtmfmode'] : "rfc2833") . "\n";
                            $peers .= 'host=' . $peer['host'] . "\n";
                            $peers .= 'qualify=' . ($peer['qualify'] == "no" ? "no" : "yes") . "\n";
                            $peers .= 'nat=' . $peer['nat'] . "\n";
                            $peers .= 'disallow=' . $peer['disallow'] . "\n";
                            $peers .= 'allow=' . $allow . "\n";
                            $peers .= "\n";
                        } else if ($trunk->type === "SNEPIAX2") {
                            /* Assemble Extension entries */
                            $peers .= '[' . $peer['defaultuser'] . "]\n";
                            $peers .= 'type=' . $peer['type'] . "\n";
                            $peers .= 'username=' . $peer['defaultuser'] . "\n";
                            $peers .= 'secret=' . $peer['defaultuser'] . "\n";
                            $peers .= 'context=' . $peer['context'] . "\n";
                            $peers .= 'dtmfmode=' . ($peer['dtmfmode'] ? $peer['dtmfmode'] : "rfc2833") . "\n";
                            $peers .= 'host=' . $peer['host'] . "\n";
                            $peers .= 'qualify=' . ($peer['qualify'] == "no" ? "no" : "yes") . "\n";
                            $peers .= 'nat=' . $peer['nat'] . "\n";
                            $peers .= 'disallow=' . $peer['disallow'] . "\n";
                            $peers .= 'allow=' . $allow . "\n";
                            $peers .= 'trunk=yes' . "\n";
                            $peers .= 'requirecalltoken=no' . "\n";
                            $peers .= "\n";
                        } else if ($trunk->dialmethod != "NOAUTH") {
                            /* Assemble trunk entries */
                            $peers .= '[' . $peer['defaultuser'] . "]\n";
                            $peers .= 'type=' . $peer['type'] . "\n";
                            $peers .= 'context=' . $peer['context'] . "\n";
                            $peers .= ( $peer['fromdomain'] != "") ? ('fromdomain=' . $peer['fromdomain'] . "\n") : "";
                            $peers .= ( $peer['fromuser'] != "") ? ('fromuser=' . $peer['fromuser'] . "\n") : "";
                            $peers .= 'dtmfmode=' . ($peer['dtmfmode'] ? $peer['dtmfmode'] : "rfc2833") . "\n";
                            $peers .= 'host=' . $peer['host'] . "\n";
                            $peers .= 'qualify=' . $peer['qualify'] . "\n";
                            $peers .= 'nat=' . $peer['nat'] . "\n";
                            $peers .= 'disallow=' . $peer['disallow'] . "\n";
                            $peers .= 'allow=' . $allow . "\n";

                            if ($peer['port'] != "") {
                                $peers .= 'port=' . $peer['port'] . "\n";
                            }
                            if ($peer['call-limit'] != "" && $trunk->type == "SIP") {
                                $peers .= 'call-limit=' . $peer['call-limit'] . "\n";
                            }
                            if ($trunk->insecure != "") {
                                $peers .= 'insecure=' . $trunk->insecure . "\n";
                            }
                            if ($trunk->domain != "" && $trunk->type == "SIP") {
                                $peers .= 'domain=' . $trunk->domain . "\n";
                            }
                            // if ($trunk->type == "IAX2") {
                            //     $peers .= 'trunk=' . $peer['trunk'] . "\n";
                            // }

                            $name_of_user = $trunk->type == "IAX2" ? 'username=' : 'defaultuser=';
                            $peers .=  $name_of_user . $peer['defaultuser'] . "\n";
                            $peers .= 'secret=' . $peer['secret'] . "\n";

                            $peers .= "\n";
                        }
                        if ($peer['port'] != "") {
                            $trunk_port = ':' . $peer['port'];
                        }
                        if($trunk->reverse_auth && $trunk->type == 'IAX2'){
                            $trunk_config .= ( $trunk->dialmethod != "NOAUTH" && !preg_match("/SNEP/", $trunk->type) ? "register => " . $peer['defaultuser'] . ":" . $peer['secret'] . "@" . $peer['host'] . $trunk_port . "\n" : "");
                        }else if($trunk->reverse_auth){
                          $trunk_config .= ( $trunk->dialmethod != "NOAUTH" && !preg_match("/SNEP/", $trunk->type) ? "register => " . $peer['defaultuser'] . ":" . $peer['secret'] . "@" . $peer['host'] . $trunk_port . "/" . $peer['defaultuser'] . "\n" : "");
                        }



                    // } elseif($tech != 'sip') {
                    }else{
                        /* Assemble Extension entries */
                        $peers .= '[' . $peer['name'] . "]\n";
                        $peers .= 'type=' . $peer['type'] . "\n";
                        $peers .= 'context=' . $peer['context'] . "\n";
                        $peers .= 'host=' . $peer['host'] . "\n"; # dinamyc
                        $peers .= 'secret=' . $peer['secret'] . "\n";
                        $peers .= 'callerid=' . $peer['callerid'] . "\n";
                        $peers .= 'dtmfmode=' . ($peer['dtmfmode'] ? $peer['dtmfmode'] : "rfc2833") . "\n";
                        $peers .= 'nat=' . $peer['nat'] . "\n";
                        $peers .= 'qualify=' . $peer['qualify'] . "\n";
                        $peers .= 'disallow=' . $peer['disallow'] . "\n";
                        $peers .= 'allow=' . $allow . "\n";
                        $peers .= 'defaultuser=' . $peer['name'] . "\n";
                        $peers .= 'cancallforward=' . $peer['cancallforward'] . "\n";
                        $peers .= ( $peer['peer_type'] != "R") ? ('fromuser=' . $peer['fromuser'] . "\n") : "";
                        $peers .= 'call-limit=' . $peer['call-limit'] . "\n";
                        $peers .= 'directmedia=' . $peer['directmedia'] . "\n";
                        $peers .= "\n";

                        if($peer['blf'] == 'yes'){
                          $peers_hint .= "exten => {$peer['name']},hint,{$peer['canal']}\n";
                        }
                    }
                }
            }

            $trunkcont = str_replace(".conf", "-trunks.conf", $header) . $trunk_config;
            file_put_contents($trunkFileConf, $trunkcont);

            $content = $header . $peers;

            file_put_contents($extenFileConf, $content);

            file_put_contents($hintFileConf, $peers_hint);
        }

        // Forcing asterisk to reload the configs
        $asteriskAmi = PBX_Asterisk_AMI::getInstance();
        $asteriskAmi->Command("sip reload");
        $asteriskAmi->Command("dialplan reload");
        $asteriskAmi->Command("iax2 reload");
    }

}
