<?php
/**
 *  This file is part of SNEP.
 *  Para territ�rio Brasileiro leia LICENCA_BR.txt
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
 */

/**
 * Valid recording name: no path separators, no traversal, safe characters.
 */
function snep_valid_record_name($value) {
	if (!is_string($value) || $value === '') {
		return false;
	}
	if (strpos($value, '..') !== false || strpos($value, '/') !== false || strpos($value, '\\') !== false) {
		return false;
	}
	return (bool) preg_match('/^[0-9A-Za-z_.-]+$/', $value);
}

$id = isset($_GET['id']) ? $_GET['id'] : null;
$file = isset($_GET['file']) ? $_GET['file'] : null;

if ($id === null && $file === null) {
	echo "{'status':'error','message':'Esperando id como argumento!'}";
	exit(1);
} elseif ($id !== null) {
	if (!snep_valid_record_name($id)) {
		echo "{'status':'error','message':'Invalid id'}";
		exit(1);
	}
	$exp_data = preg_match("/^[0-9]+_([0-9]+)_/",$id,$data) ? $data[1] : '';
	$pattern = '/(20[12][0-9])([0-9][0-9])([0-9][0-9])/';
	$replacement = '$1-$2-$3';
	$data = preg_replace($pattern,$replacement,$exp_data);
	if(file_exists("$id.WAV")){
		header("Location: $id.WAV");
	}elseif(file_exists("$id.wav")){
		header("Location: $id.wav");
	}elseif(file_exists("storage1/$id.WAV")){
		header("Location: storage1/$id.WAV");
	}elseif(file_exists("storage1/$id.wav")){
		header("Location: storage1/$id.wav");
	}elseif(file_exists("$data/$id.WAV")){
		header("Location: $data/$id.WAV");
	}elseif(file_exists("$data/$id.wav")){
		header("Location: $data/$id.wav");
	}elseif(file_exists("storage1/$data/$id.WAV")){
		header("Location: storage1/$data/$id.WAV");
	}elseif(file_exists("storage1/$data/$id.wav")){
		header("Location: storage1/$data/$id.wav");
	}else{
		echo "{'status':'error','message':'File $id not found','date':'$data'}";
	}

} elseif ($file !== null) {
	if (!snep_valid_record_name($file)) {
		echo "{'status':'error','message':'Invalid file'}";
		exit(1);
	}
	$exp_data = preg_match("/^[0-9]+_([0-9]+)_/",$file,$data) ? $data[1] : '';
	$pattern = '/(20[12][0-9])([0-9][0-9])([0-9][0-9])/';
	$replacement = '$1-$2-$3';
	$data = preg_replace($pattern,$replacement,$exp_data);
	if(file_exists("$file")){
		header("Location: $file");
	}elseif(file_exists("storage1/$file")){
		header("Location: storage1/$file");
	}elseif(file_exists("$data/$file")){
		header("Location: $data/$file");
	}elseif(file_exists("storage1/$data/$file")){
		header("Location: storage1/$data/$file");
	}else{
		echo "{'status':'error','message':'File $file not found','date':'$data'}";
	}

}
