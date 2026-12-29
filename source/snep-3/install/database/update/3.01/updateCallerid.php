<?php
/**
 *  This file is part of SNEP.
 *
 *  SNEP is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  SNEP is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with SNEP.  If not, see <http://www.gnu.org/licenses/>.
 *
 *  This routine update callerid for used module billing and should
 *  be performed when migrating from versions prior to 3.0 stable release.
 *
 *  @author : Opens Developers Team
 *  @package : snep
 *  @version : 3.0 - 2016, march
 *
 */

require_once dirname(__FILE__) . '/../../../../includes/snep_config_path.php';

$config = parse_ini_file(snep_config_file(), true);

try {
    $dsn = "mysql:host={$config['ambiente']['db.host']};dbname={$config['ambiente']['db.dbname']};charset=utf8";
    $pdo = new PDO($dsn, $config['ambiente']['db.username'], $config['ambiente']['db.password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $update = $pdo->prepare("UPDATE peers SET callerid = ? WHERE name = ?");
    $rows = $pdo->query("SELECT callerid,name FROM peers")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $consulta) {
        $nameValue = explode("<", $consulta['callerid']);
        if (count($nameValue) <= 1) {
            $new_callerid = $consulta['callerid'] . " <" . $consulta['name'] . ">";
        } else {
            $new_callerid = $consulta['callerid'];
        }
        $update->execute(array($new_callerid, $consulta['name']));
    }
} catch (PDOException $e) {
    die($e->getMessage());
}
