<?php
/**
 * Regenerates the SNEP Asterisk interface files (snep-sip.conf, snep-iax2.conf,
 * trunks) from the database and reloads Asterisk via AMI.
 * Run inside the snep container: php /tmp/regenerate_conf.php
 */
set_include_path('/var/www/html/snep/lib' . PATH_SEPARATOR . get_include_path());

require_once 'Snep/Config.php';
Snep_Config::setConfigFile(Snep_Config::getConfigFile());
$config = Snep_Config::getConfig();

require_once 'Zend/Loader/Autoloader.php';
Zend_Loader_Autoloader::getInstance()->registerNamespace(array('Snep_', 'PBX_', 'Asterisk_'));
Zend_Registry::set('config', $config);

$logger = Snep_Logger::getInstance();
$logger->addWriter(new Zend_Log_Writer_Stream('php://stdout'));

Snep_InterfaceConf::loadConfFromDb();
echo "interface configuration regenerated\n";
