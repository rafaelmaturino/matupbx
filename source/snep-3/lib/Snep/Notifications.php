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
 * Snep Notifications
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2015 Opens Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */
class Snep_Notifications {

	/**
     * getNotification -
     * @return <string> HTML rendered with notifications
     */
		 public function getNotifications($url) {

         $i18n = Zend_Registry::get("i18n");
         $html = "";
         $notifications = self::getAll();

         if($notifications){

 	        foreach ($notifications as $key => $notification) {

                 // number of notifications in the top menu
                 if($key < 3){
     	            $html .= "<li><a href=".$url."/index.php/default/notifications?id=".$notification['id'].">";
     	            $html .= "<div><strong>".$notification['title']."</strong>";
     	            $html .= "<span class='pull-right text-muted'><em>".date("d/m/Y G:i:s", strtotime($notification['creation_date']))."</em>";
     	            $html .= "</spam></div>";
     	            $html .= "<div>".substr($notification['message'], 0,30).'...</div></a></li>';

     	            if($key < 2){
     	            	$html .= "<li class='divider'></li>";
     	            }
                 }
 	        }

 	        $html .= "<li class='divider'></li><li><a class='text-center' ";
 	        $html .= "href='".$url."/index.php/default/notifications?id=all'>";
 	        $html .= "<strong>".$i18n->translate('Read All Messages')."</strong>";
 	        $html .= "</a></li>";


 	    }else{

 	    	$html .= "<li><a class='text-center'>";
        $html .= "<strong>".$i18n->translate('You have no notifications')."</strong>";
        $html .= "</a></li>";

 	    }

      return $html;
   }

		/**
     * Method to get all profiles
     * @return <array> $notifications
     */
    public static function getAll() {
				// Notifications are local (core_notifications). The legacy call
				// to api.opens.com.br was removed in the MatuPBX migration.
				$db = Zend_registry::get('db');
				$select = $db->select()
					->from("core_notifications")
					->order("creation_date DESC");
				$stmt = $db->query($select);
				$result = $stmt->fetchAll();
				$out = array();
				foreach ($result as $row) {
					$obj = new stdClass();
					$obj->id = isset($row['id']) ? (int) $row['id'] : (isset($row['id_itc']) ? (int) $row['id_itc'] : 0);
					$obj->title = isset($row['title']) ? $row['title'] : '';
					$obj->message = isset($row['message']) ? $row['message'] : '';
					$obj->creation_date = isset($row['creation_date']) ? $row['creation_date'] : '';
					$obj->status = !empty($row['read']) ? 'read' : 'unread';
					$out[] = $obj;
				}
				return $out;
    }

/**
     * Method to get date last notification
     * @return <array> $notification
     */
    public function getDateLastNotification() {

        $db = Zend_registry::get('db');

        $select = $db->select()
                ->from("core_notifications", array("id_itc"))
                ->order("id_itc DESC");

        $stmt = $db->query($select);
        $notification = $stmt->fetch();
        $last_notification = $notification["id_itc"];

        return $last_notification;
    }


		/**
     * Get notification where not read
     * @return <array> $notification
     */
    public static function getNoView() {

			$notifications = self::getAll();
			$notification = array();
			if($notifications){
				foreach ($notifications as $key => $value) {
					if($value->status == 'unread'){
						array_push($notification, $value);
					}
				}

			}

      return $notification;
    }

		/**
     * Method to get all profiles
     * @return <array> $notifications
     */
    public static function getNotification($id) {
				$db = Zend_registry::get('db');
				$select = $db->select()
					->from("core_notifications")
					->where("id = ? OR id_itc = ?", (int) $id, (int) $id)
					->limit(1);
				$stmt = $db->query($select);
				$row = $stmt->fetch();
				if (!$row) {
					return null;
				}
				$obj = new stdClass();
				$obj->id = isset($row['id']) ? (int) $row['id'] : (int) $id;
				$obj->title = isset($row['title']) ? $row['title'] : '';
				$obj->message = isset($row['message']) ? $row['message'] : '';
				$obj->creation_date = isset($row['creation_date']) ? $row['creation_date'] : '';
				$obj->status = !empty($row['read']) ? 'read' : 'unread';
				return $obj;
    }

/**
     * Get notification warning where not read
     * @return <boolean>
     */
    public function getNotificationWarning() {

        $db = Zend_registry::get('db');

        $select = $db->select()
                ->from("core_notifications")
                ->where("core_notifications.read = ?",false)
                ->where("core_notifications.title = ?","Warning")
                ->order("creation_date DESC");

        $stmt = $db->query($select);
        $notification = $stmt->fetch();


        if(is_array($notification)){
            $notification = true;
        }

        return $notification;
    }


		/**
     * setRead - Update core_notifications while user notification read
     * @param <int> $id
     */
    public static function setRead($id) {
				$db = Zend_registry::get('db');
				$where = $db->quoteInto('id = ? OR id_itc = ?', (int) $id);
				// quoteInto binds only the first placeholder in older ZF; do it manually:
				$where = 'id = ' . (int) $id . ' OR id_itc = ' . (int) $id;
				$db->update('core_notifications', array('read' => 1), $where);
				return true;
    }

/**
     * addNotification - Method to add notification a snep
     * @param <string> $title
     * @param <string> $notification
     */
    public static function addNotification($title,$message,$id_itc,$from) {


    }


		/**
     * Method to remove a Notification
     * @param <int> $id
     */
    public static function removeNotification($id) {
				$db = Zend_registry::get('db');
				$where = 'id = ' . (int) $id . ' OR id_itc = ' . (int) $id;
				$db->delete('core_notifications', $where);
				return true;
    }

}
?>
