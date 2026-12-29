<?php
/**
 * AMI integration check for the SNEP recovery environment.
 * Run inside the snep container: php /tmp/ami_check.php
 */
set_include_path('/var/www/html/snep/lib' . PATH_SEPARATOR . get_include_path());

require_once 'Snep/Config.php';
Snep_Config::setConfigFile(Snep_Config::getConfigFile());
$config = Snep_Config::getConfig();

require_once 'Zend/Loader/Autoloader.php';
Zend_Loader_Autoloader::getInstance()->registerNamespace(array('Snep_', 'PBX_', 'Asterisk_'));
Zend_Registry::set('config', $config);

// AMI logging requires a configured Zend_Log writer.
$logger = Snep_Logger::getInstance();
$logger->addWriter(new Zend_Log_Writer_Stream('php://stdout'));

$ami = PBX_Asterisk_AMI::getInstance();
$resp = $ami->Command('core show version');
echo json_encode($resp, JSON_PRETTY_PRINT), PHP_EOL;
