<?php

/*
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

require_once '../../../includes/functions.php';


/**
 * Services Contact
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2017 OpenS Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */
class ContactsService implements SnepService {

    /**
     * Execute action
     * URL: http://127.0.0.1/snep/modules/default/api/?service=Contact&phone=4899999999&name=Xxxxx
     */
    public function execute() {

    	$config = Zend_Registry::get('config');
      $db = Zend_registry::get('db');

      $phone = null;
      $name = null;

      // get by phone
      if(isset($_GET["phone"])){
        $phone = $_GET["phone"];
      }

      if(isset($_GET["callerid"])){
        $phone = $_GET["callerid"];
      }

      // get by name
      if(isset($_GET["name"])){
        $name = $_GET["name"];
      }

      if($phone === null && $name === null){
        return array("status" => "fail", "message" => "Invalid option. Inform: phone, callerid or name.");
      }

      if($phone !== null){
        $where = "contacts_phone.phone like " . $db->quote('%' . $phone);
      } else {
        $where = "contacts_names.name like " . $db->quote('%' . $name);
      }

      $select = "select contacts_phone.phone as phone,
      contacts_names.name as name, contacts_group.name as group_name
      from contacts_phone inner join contacts_names
      on contacts_names.id = contacts_phone.contact_id
      inner join contacts_group on contacts_names.group = contacts_group.id
      where {$where}";

      $stmt = $db->query($select);
      $contact = $stmt->fetch();

      if(!empty($contact)){
        $result = array(
          "status" => "ok",
          "contact" => $contact,
          "desc" => $contact['name'] . ' - ' . $contact['group_name']
        );
        if(isset($_GET['redirect']) && $_GET['redirect']){
          $result["return"] = $contact['group_name'];
        }

      	return $result;

    	}else{
    		return array("status" => "empty", "message" => "No entries found.");
    	}

    }

}
