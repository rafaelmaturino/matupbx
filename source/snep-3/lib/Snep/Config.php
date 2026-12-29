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

require_once "Zend/Config/Ini.php";

/**
 * Classe estática para facilitar a obtenção das configurações do Snep.
 *
 * @author Henrique Grolli Bassotto
 */
abstract class Snep_Config {

    /**
     * Default configuration file (outside the web root).
     */
    const DEFAULT_CONFIG_FILE = '/etc/snep/setup.conf';

    /**
     * Objeto que armazena as configurações do snep.
     *
     * @var Zend_Config
     */
    protected static $config;

    /**
     * getConfigFile - Resolves the setup.conf location.
     * Order: SNEP_CONFIG_FILE env var, /etc/snep/setup.conf, legacy webroot file.
     * @return string
     */
    public static function getConfigFile() {
        $env = getenv('SNEP_CONFIG_FILE');
        if ($env !== false && $env !== '' && file_exists($env)) {
            return $env;
        }
        if (file_exists(self::DEFAULT_CONFIG_FILE)) {
            return self::DEFAULT_CONFIG_FILE;
        }
        if (defined('APPLICATION_PATH') && file_exists(APPLICATION_PATH . '/includes/setup.conf')) {
            return APPLICATION_PATH . '/includes/setup.conf';
        }
        return self::DEFAULT_CONFIG_FILE;
    }

    /**
     * Retorna o objeto que armazena as configurações do snep.
     *
     * @return Zend_Config $config
     */
    public static function getConfig() {
        if(self::$config === null) {
            self::setConfigFile(self::getConfigFile());
        }

        return self::$config;
    }

    /**
     * Instancia um novo objeto de configurações para o snep a partir de um
     * caminho para um  arquivo .ini
     */
    public static function setConfigFile($file) {
        if (file_exists($file)) {
            $config = new Zend_Config_Ini($file);
            self::$config = $config;
        } else {
            throw new Exception("Fatal Error: configuration file not found: $file");
        }
    }

    /**
     * Get configuration on Snep and modules
     * @param <string> $module
     * @return <array> $configuration
     */
    public function getAllConfiguration($module) {

        $db = Zend_registry::get('db');

        $select = $db->select()
                ->from("core_config")
                ->where("core_config.config_module = ?",$module);

        $stmt = $db->query($select);
        $configs = $stmt->fetchAll();

        return $configs;
    }

    /**
     * Get configuration on Snep and modules
     * @param <string> $module
     * @param <string> $key
     * @return <array> $configuration
     */
    public static function getConfiguration($module, $key) {

        $db = Zend_registry::get('db');

        $select = $db->select()
                ->from("core_config")
                ->where("core_config.config_module = ?",$module)
                ->where("core_config.config_name = ?",$key);

        $stmt = $db->query($select);
        $configs = $stmt->fetch();

        return $configs;
    }

}
