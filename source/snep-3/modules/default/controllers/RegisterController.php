<?php

/*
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
 */

/**
 * Controller for register
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2015 OpenS Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */
class RegisterController extends Zend_Controller_Action {

    /**
     * indexAction
     */
    public function indexAction() {

        // Opens ITC registration API removed in the MatuPBX migration.
        // MatuPBX runs fully offline; there is no external registration.
        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Register MatuPBX")));
        $this->view->error_message = $this->view->translate("External registration (Opens ITC) was removed in MatuPBX. This server runs offline, with no external dependency.");
        $this->view->error_back_button = "window.location.href='" . $this->getFrontController()->getBaseUrl() . "/default/index/index'";
        $this->renderScript('error/sneperror.phtml');
    }


}
