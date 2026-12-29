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

require_once "Snep/Db.php";
require_once "PBX/Trunks.php";
require_once "PBX/Usuarios.php";

/**
 * Classe para facilitar a recuperação de interfaces do banco
 * de dados.
 *
 * NOTA: interfaces DEVEM POSSUIR DONO, seja ramal ou tronco.
 *
 * Classe "portada" da versão 3 do snep. Foram retiradas algumas funcionalidades
 * mas mantidas suas assinaturas para que possam ser restauradas ou implementadas
 * ao longo do tempo.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2010 OpenS Tecnologia
 * @author Henrique Grolli Bassotto
 */
class PBX_Interfaces {

    private $interfaceList;

    public function __construct() {
        $this->interfaceList = array();
    }

    /**
     * addInterface - Adiciona interfaces na lista de inclusão.
     * @param <object> Snep_Interface $interface
     */
    public function addInterface($interface) {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * commit - Executa a inclusão no banco de dados
     */
    public function commit() {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * delete - Remove interfaces do banco de dados.
     * @param <string> id da interface a ser removida do banco de dados do snep.
     */
    public static function delete($interface_id) {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * get - Retorna uma instancia de interface a partir de sua persistencia
     * no banco de dados do Snep
     * @param <int> Id da interface no banco
     * @return PBX_Asterisk_Interface do tipo correspondente ao presente no banco
     */
    public static function get($id) {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * getAll - Retorna todas as interfaces do banco de dados em um array.
     * Esse metodo também pode retornar todas as classes de um tipo
     * específico
     *
     * @param <string> Tipo da interface a serem retornadas no array
     * (SIP, IAX2, etc)
     * @return array associativo com as interfaces encontradas.
     */
    public static function getAll($tipo = 'all') {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * getChannelOwner - Procura o dono de uma interface baseado em canal.
     *
     * @param <string> $channel Canal da interface
     * @return <object> Objeto que representa o dono da interface (se houver)
     */
    public static function getChannelOwner($channel) {
        $db = Snep_Db::getInstance();

        $select = $db->select()
                     ->from('trunks');

        $trunk_ifaces = $db->query($select)->fetchAll();

        foreach ($trunk_ifaces as $interface) {
            if(preg_match("#^{$interface['id_regex']}$#i", $channel)) {
                return PBX_Trunks::get($interface['id']);
            }
            // Asterisk 24/PJSIP: inbound trunk channel is PJSIP/<trunk-name>-xxxxxx
            // (endpoint named after the trunk, e.g. PJSIP/1-00000000), while
            // trunks.canal/id_regex still hold legacy SIP/<number>. Match the
            // PJSIP endpoint name too, otherwise srcObj=null and T:<id> rules
            // never match inbound calls.
            if (preg_match('#^PJSIP/([^\s\-/]+)#i', $channel, $cm) && $cm[1] === $interface['name']) {
                return PBX_Trunks::get($interface['id']);
            }
        }

        $select = $db->select()
                     ->from('peers')
                     ->where("name != 'admin' AND peer_type='R'");

        $interfaces = $db->query($select)->fetchAll();

        // Asterisk 24/PJSIP channels are PJSIP/<exten>; peers are stored as
        // SIP/<exten> (legacy chan_sip naming). Match the extension part too,
        // otherwise getChannelOwner() returns null and no business rule matches
        // (call plays 'invalid' and hangs up).
        $channelExten = null;
        if (preg_match('#^(?:PJSIP|SIP)/([^\s\-\/]+)#i', $channel, $cm)) {
            $channelExten = $cm[1];
        }
        foreach ($interfaces as $interface) {
            $peerExten = preg_replace('#^(?:PJSIP|SIP)/#i', '', $interface['canal']);
            if(preg_match("#^{$interface['canal']}$#i", $channel)
               || preg_match("#^PJSIP/{$peerExten}$#i", $channel)
               || (strpos(strtoupper($channel), 'PJSIP/') === 0 && $channelExten !== null && $channelExten === $peerExten)
               || preg_match("#^Manual/{$channel}$#i", $interface['canal'])) {



                $exten = PBX_Usuarios::get($interface['name']);

                if(class_exists("Agents_Manager")) {
                    // Identify if user is logged in as agent
                    $agent = Agents_Manager::isExtenLogged($exten->getNumero());
                    $agent_ = Agents_Manager::get($agent);
                    if($agent !== false) {
                        $agent_obj = new Agents_Agent();
                        $agent_obj->setExtension($exten);
                        $agent_obj->setCode($agent);
                        $agent_obj->setName($agent_['name']);

                        return $agent_obj;
                    }
                }

                return $exten;
            }
        }

        return null;
    }

    /**
     * reconfigure - Força reconfiguração de todas as interfaces. Chama
     * as configurações efetivas das interfaces no banco de dados para que
     * seja reconstruida a configuração real das mesmas
     */
    public static function reconfigure() {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * register - Faz o armazenamento de uma interface no banco de dados de
     * interfaces do snep
     *
     * @param <string> Interface a ser registrada no banco de dados.
     * @return id que foi atribuido pelo banco a nova interface
     */
    public static function register($interface) {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
     * update - Atualiza configurações de interface no banco de dados.
     *
     * Funcionamento:
     *   Esse método só opera com objetos que herdem a classe
     * PBX_Asterisk_Interface, e que tenha siddo gerada por essa mesma
     * classe, ou seja, que possuam o atributo ID válido e correspondente
     * ao da interface a ser atualizado.
     *
     * Esse método também faz atualização de tipo. Ou seja, um tipo de
     * interface pode ser alterado mantendo o mesmo id.
     *
     * @param <string> Interface a ser armazenada no banco de dados no lugar da
     * interface de mesmo id.
     */
    public static function update($interface) {
        throw new Exception("Not supported by this version of Snep");
    }

    /**
    * getCodecs - get all codecs available in the asterisk
    * @return <array> id, name, format, description
    */
    public static function getCodecs(){

      $codecs = array();
      try {
        $asterisk = PBX_Asterisk_AMI::getInstance();
        $codecs_data = $asterisk->Command("core show codecs");
      } catch (Exception $e) {
        // AMI indisponível: devolve a lista padrão de áudio (form não quebra)
        return self::defaultCodecs();
      }
      if (!isset($codecs_data['data']) || $codecs_data['data'] === '') {
        return self::defaultCodecs();
      }
      $codecs_a = preg_split("/\n/", $codecs_data['data']);
      foreach ($codecs_a as $key => $value) {
        if(preg_match('/^\s+([0-9]+)\s+(\w+)\s+(\w+)\s+(\w+)\s+/', $value, $matches)){
          array_push($codecs,array(
            'id' => $matches[1],
            'name' => $matches[3],
            'format' => $matches[4],
            'type' => $matches[2]
          ));
        }
      }

      if (count($codecs) == 0) {
        return self::defaultCodecs();
      }
      return $codecs;
    }

    public static function defaultCodecs(){
      return array(
        array('id' => 4, 'name' => 'alaw', 'format' => 'alaw', 'type' => 'audio'),
        array('id' => 0, 'name' => 'ulaw', 'format' => 'ulaw', 'type' => 'audio'),
        array('id' => 8, 'name' => 'adpcm', 'format' => 'adpcm', 'type' => 'audio'),
        array('id' => 6, 'name' => 'g726', 'format' => 'g726', 'type' => 'audio'),
        array('id' => 24, 'name' => 'g722', 'format' => 'g722', 'type' => 'audio'),
        array('id' => 9, 'name' => 'slin', 'format' => 'slin', 'type' => 'audio'),
        array('id' => 16, 'name' => 'gsm', 'format' => 'gsm', 'type' => 'audio'),
      );
    }
}
