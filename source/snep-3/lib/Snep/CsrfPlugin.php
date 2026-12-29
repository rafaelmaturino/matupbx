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
 * CSRF protection plugin.
 *
 * - Rejects state changing requests (POST/PUT/DELETE) coming from another
 *   origin when no valid token is supplied.
 * - Injects the hidden token field into every POST form of HTML responses,
 *   so the original views do not need to be rewritten.
 *
 * Requests without Origin/Referer (command line tools, AGI, API clients)
 * are not browser driven and therefore are not blocked; when a browser
 * sends one of those headers it must match the current host.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2026 SNEP Restore
 */
class Snep_CsrfPlugin extends Zend_Controller_Plugin_Abstract {

    /**
     * preDispatch - Validates the request origin for state changing methods.
     */
    public function preDispatch(Zend_Controller_Request_Abstract $request) {
        if (!$request instanceof Zend_Controller_Request_Http) {
            return;
        }

        $method = strtoupper($request->getMethod());
        if (!in_array($method, array('POST', 'PUT', 'DELETE'))) {
            return;
        }

        if (Snep_Csrf::isValid($request->getParam('_csrf'))) {
            return;
        }

        $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : null;
        $referer = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : null;

        if ($origin !== null) {
            if (!self::sameOrigin($origin)) {
                $this->forbid($request);
            }
        } elseif ($referer !== null) {
            if (!self::sameOrigin($referer)) {
                $this->forbid($request);
            }
        }
    }

    /**
     * forbid - Forwards a blocked request to the error page with HTTP 403.
     * Exceptions thrown by plugin preDispatch are not handled by the ZF
     * error handler, so the request is redirected instead of thrown.
     * @param Zend_Controller_Request_Abstract $request
     */
    private function forbid(Zend_Controller_Request_Abstract $request) {
        $this->getResponse()->setHttpResponseCode(403);
        $request->setModuleName('default')
                ->setControllerName('error')
                ->setActionName('sneperror')
                ->setParam('error_type', 'error')
                ->setParam('error_title', 'Forbidden')
                ->setParam('error_message', 'Invalid request origin. Please go back and try again.')
                ->setParam('error_buttons', false);
    }

    /**
     * postDispatch - Adds the hidden CSRF field to POST forms.
     */
    public function postDispatch(Zend_Controller_Request_Abstract $request) {
        $response = $this->getResponse();
        if (!$response instanceof Zend_Controller_Response_Http) {
            return;
        }

        $body = $response->getBody();
        if ($body === '' || stripos($body, '</form>') === false) {
            return;
        }

        foreach ($response->getHeaders() as $header) {
            if (strtolower($header['name']) === 'content-type'
                    && stripos($header['value'], 'html') === false) {
                return;
            }
        }

        $token = Snep_Csrf::getToken();
        $field = '<input type="hidden" name="_csrf" value="' . $token . '">';

        $body = preg_replace_callback(
            '/(<form\b[^>]*>)(.*?)(<\/form>)/is',
            function ($match) use ($field) {
                if (!preg_match('/\bmethod\s*=\s*["\']?post/i', $match[1])) {
                    return $match[0];
                }
                if (strpos($match[2], 'name="_csrf"') !== false) {
                    return $match[0];
                }
                return $match[1] . $field . $match[2] . $match[3];
            },
            $body
        );

        $response->setBody($body);
    }

    /**
     * sameOrigin - Checks an Origin/Referer URL against the current host.
     * @param string $url
     * @return boolean
     */
    private static function sameOrigin($url) {
        $parts = parse_url($url);
        if (!$parts || !isset($parts['host'])) {
            return false;
        }

        $host = $parts['host'];
        if (isset($parts['port'])) {
            $port = (int) $parts['port'];
        } else {
            $port = (isset($parts['scheme']) && strtolower($parts['scheme']) === 'https') ? 443 : 80;
        }

        $server = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $_SERVER['SERVER_NAME'];
        $serverParts = explode(':', $server);
        $serverHost = $serverParts[0];
        if (isset($serverParts[1])) {
            $serverPort = (int) $serverParts[1];
        } else {
            $serverPort = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 443 : 80;
        }

        return strcasecmp($host, $serverHost) === 0 && $port === $serverPort;
    }

}
