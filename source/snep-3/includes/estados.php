<?php
/*
 *  This file is part of SNEP.
 *  Para território Brasileiro leia LICENCA_BR.txt
 *  All other countries read the following disclaimer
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
 *  Provide <select> option list for cyties
 */

require_once __DIR__ . '/snep_config_path.php';
$setup = parse_ini_file(snep_config_file());

$idpais = isset($_GET['pais']) ? $_GET['pais'] : '';

try {
    $dsn = "mysql:host={$setup['db.host']};dbname={$setup['db.dbname']};charset=utf8";
    $conn = new PDO($dsn, $setup['db.username'], $setup['db.password']);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if (is_numeric($idpais)) {  // use core_cnl (connection with ITC)
        $stmt = $conn->prepare("SELECT id,name FROM core_state WHERE country_id = ?");
        $stmt->execute(array((int) $idpais));
    } else {
        $stmt = $conn->prepare("SELECT id,name FROM core_cnl_city WHERE country = ?");
        $stmt->execute(array($idpais));
    }

    if ($idpais != 1) {
        echo "<option value=28>Others</option>" ;
    } else {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo "<option value='" . htmlspecialchars($row['id']) . "'>" . htmlspecialchars($row['name']) . "</option>";
        }
    }
} catch (PDOException $e) {
    // Keep the page usable when the database is unavailable.
}
