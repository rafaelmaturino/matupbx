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
 * HTML output helpers.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2026 SNEP Restore
 */
class Snep_Html {

    /**
     * escape - Escapes a value for HTML text or attribute context.
     * ENT_QUOTES covers both quote styles; ENT_SUBSTITUTE keeps invalid
     * legacy encodings from producing an empty string.
     * @param mixed $value
     * @return string
     */
    public static function escape($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

}
