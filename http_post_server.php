<?php

	if(isset($_POST['location']) && $_POST['location']=='103001'){
		include('connection_robinsons.php');
	}
	
	else{
		include('connection.php');	
	}
	
	/*
	 * Input helpers. Blank, missing or non-numeric numeric fields default to 0
	 * (on PHP 8 the old "$_POST[x] + 0" pattern threw a fatal TypeError, and ''
	 * in a numeric column is rejected by strict-mode MariaDB). Blank or invalid
	 * demand times become '' and are stored as NULL. Returned values are
	 * validated, so they are safe to put in SQL.
	 */
	function post_number($key, $alias = null) {
		$value = isset($_POST[$key]) ? $_POST[$key] : ($alias !== null && isset($_POST[$alias]) ? $_POST[$alias] : null);
		if (is_string($value)) $value = trim($value);
		return (is_scalar($value) && is_numeric($value) && is_finite((float) $value)) ? $value + 0 : 0;
	}
	function post_datetime($key) {
		$value = (isset($_POST[$key]) && is_scalar($_POST[$key])) ? trim(str_replace('%20', ' ', (string) $_POST[$key])) : '';
		$date = DateTime::createFromFormat('!Y-m-d H:i:s', $value);
		/* Gateways send placeholders such as "20" when a demand time is unavailable. */
		return ($date !== false && $date->format('Y-m-d H:i:s') === $value) ? $value : '';
	}
	function sql_datetime($value) {
		return $value === '' ? "NULL" : "'$value'";
	}

	$save_to_meter_data = (int) post_number('save_to_meter_data');
	$meter_id = mysqli_real_escape_string($conn, isset($_POST['meter_id']) ? (string) $_POST['meter_id'] : '');

	$location = mysqli_real_escape_string($conn, isset($_POST['location']) ? (string) $_POST['location'] : '');

	$_datetime = mysqli_real_escape_string($conn, isset($_POST['datetime']) ? (string) $_POST['datetime'] : '');
	$datetime = str_replace('%20',' ',$_datetime);

	$vrms_a = post_number('vrms_a');
	$vrms_b = post_number('vrms_b');
	$vrms_c = post_number('vrms_c');

	/* Line-to-line voltages */
	$vab = post_number('vab', 'Vab');
	$vbc = post_number('vbc', 'Vbc');
	$vca = post_number('vca', isset($_POST['Vca']) ? 'Vca' : (isset($_POST['vac']) ? 'vac' : 'Vac')); /* some gateways send "vac" */

	$irms_a = post_number('irms_a');
	$irms_b = post_number('irms_b');
	$irms_c = post_number('irms_c');

	$freq = post_number('freq');
	$pf   = post_number('pf');
	$watt = post_number('watt');

	$va  = post_number('va');
	$var = post_number('var');

	$wh_del   = post_number('wh_del');
	$wh_rec   = post_number('wh_rec');
	$wh_net   = post_number('wh_net');
	$wh_total = post_number('wh_total');

	$varh_neg   = post_number('varh_neg');
	$varh_pos   = post_number('varh_pos');
	$varh_net   = post_number('varh_net');
	$varh_total = post_number('varh_total');
	$vah_total  = post_number('vah_total');

	$max_rec_kw_dmd        = post_number('max_rec_kw_dmd');
	$max_rec_kw_dmd_time   = post_datetime('max_rec_kw_dmd_time');
	$max_del_kw_dmd        = post_number('max_del_kw_dmd');
	$max_del_kw_dmd_time   = post_datetime('max_del_kw_dmd_time');

	$max_pos_kvar_dmd      = post_number('max_pos_kvar_dmd');
	$max_pos_kvar_dmd_time = post_datetime('max_pos_kvar_dmd_time');
	$max_neg_kvar_dmd      = post_number('max_neg_kvar_dmd');
	$max_neg_kvar_dmd_time = post_datetime('max_neg_kvar_dmd_time');

	/*ADDITIONAL FOR SFELAPCO*/
	$v_ph_angle_a = post_number('v_ph_angle_a', 'vpha_a');
	$v_ph_angle_b = post_number('v_ph_angle_b', 'vpha_b');
	$v_ph_angle_c = post_number('v_ph_angle_c', 'vpha_c');

	$i_ph_angle_a = post_number('i_ph_angle_a', 'ipha_a');
	$i_ph_angle_b = post_number('i_ph_angle_b', 'ipha_b');
	$i_ph_angle_c = post_number('i_ph_angle_c', 'ipha_c');

	$relay_status = (int) post_number('relay_status');

	$mac_addr = mysqli_real_escape_string($conn, isset($_POST['mac_address']) ? (string) $_POST['mac_address'] : '');
	$soft_rev = mysqli_real_escape_string($conn, isset($_POST['soft_rev']) ? (string) $_POST['soft_rev'] : '');

	
	if($save_to_meter_data ==1){

		$sql = "INSERT IGNORE INTO meter_data 
                            (location,
							meter_id,
							datetime,
                            vrms_a,
							vrms_b,
							vrms_c,
							vab,
							vbc,
							vca,
                            irms_a,
							irms_b,
							irms_c,
                            freq,
							pf,
							watt,
							va,
							var,
                            wh_del,
							wh_rec,
							wh_net,
							wh_total,
                            varh_neg,
							varh_pos,
							varh_net,
							varh_total,
							vah_total,
							max_rec_kw_dmd,
							max_rec_kw_dmd_time,
							max_del_kw_dmd,
							max_del_kw_dmd_time,
						 	max_pos_kvar_dmd,
							max_pos_kvar_dmd_time,
							max_neg_kvar_dmd,
							max_neg_kvar_dmd_time,
						 	v_ph_angle_a,
							v_ph_angle_b,
							v_ph_angle_c,
						 	i_ph_angle_a,
							i_ph_angle_b,
							i_ph_angle_c,
						 	mac_addr,
							soft_rev,
							relay_status)
                 VALUES
                           ('$location',
						   '$meter_id',
						   '$datetime',
                           '$vrms_a',
						   '$vrms_b',
						   '$vrms_c',
						   '$vab',
						   '$vbc',
						   '$vca',
						   '$irms_a',
						   '$irms_b',
						   '$irms_c',
						   '$freq',
						   '$pf',
						   '$watt',
						   '$va',
						   '$var',
						   '$wh_del',
						   '$wh_rec',
						   '$wh_net',
						   '$wh_total',
						   '$varh_neg',
						   '$varh_pos',
						   '$varh_net',
						   '$varh_total',
						   '$vah_total',
						   '$max_rec_kw_dmd',
						   " . sql_datetime($max_rec_kw_dmd_time) . ",
						   '$max_del_kw_dmd',
						   " . sql_datetime($max_del_kw_dmd_time) . ",
						   '$max_pos_kvar_dmd',
						   " . sql_datetime($max_pos_kvar_dmd_time) . ",
						   '$max_neg_kvar_dmd',
						   " . sql_datetime($max_neg_kvar_dmd_time) . ",
						   '$v_ph_angle_a',
						   '$v_ph_angle_b',
						   '$v_ph_angle_c',
	  					   '$i_ph_angle_a',
						   '$i_ph_angle_b',
						   '$i_ph_angle_c',
						   '$mac_addr',
						   '$soft_rev',
					       '$relay_status'
)";	

						if (mysqli_query($conn, $sql)) {
							//echo "INSERT";
						} else {
						//echo "Error: " . $sql . "<br>" . mysqli_error($conn);		
						}
						
						/*UPDATE RTU DETAILS*/
						
						if($location!='103001'){
							
							$sql_rtu_details_update = "UPDATE meter_rtu
								   SET last_log_update = '$datetime',
								   soft_rev = '$soft_rev'
								WHERE `rtu_site_name` = '$location' and 
								mac_addr = '$mac_addr'";
						
							/*UPDATE METER DETAILS*/
							$sql_meter_details_update = "UPDATE meter_details
							   SET last_log_update = '$datetime' 
							   WHERE `meter_site_name` = '$location' and 
							   meter_name = '$meter_id' ";
						
						}else{
							
							$sql_rtu_details_update = "UPDATE meter_rtu
								   SET last_log_update = '$datetime',
								   soft_rev = '$soft_rev'
								WHERE `site_code` = '$location' and 
								gateway_mac = '$mac_addr'";	
								
							/*UPDATE METER DETAILS*/
							$sql_meter_details_update = "UPDATE meter_details
							   SET last_log_update = '$datetime' 
							   WHERE `site_code` = '$location' and 
							   meter_name = '$meter_id' ";	
								
						}		
						
						if (mysqli_query($conn, $sql_rtu_details_update)) {
						} else {
						echo "Error: " . $sql_rtu_details_update . "<br>" . mysqli_error($conn);
						}
							
						if (mysqli_query($conn, $sql_meter_details_update)) {
						} else {
						echo "Error: " . $sql_meter_details_update . "<br>" . mysqli_error($conn);
						}
						
						if($location == 'LIMA_ENERZONE'){

								/*Disabled April 23, 2024*/
								/*include('/home/powerledger/post_reading.php');*/
								
						}
						 
	}

	/*
	 * SAVE / REFRESH LIVE READING (always, including when save_to_meter_data = 1)
	 * live_meter_data keeps exactly ONE row per meter serial number (meter_id),
	 * enforced by UNIQUE KEY uq_live_meter_data_meter_id (see
	 * database/live_meter_data_unique_meter_id.sql).
	 * An existing row is only overwritten when the incoming reading is the same
	 * age or newer, so back-filled historical uploads never replace a fresher
	 * live value.
	 */
	$live_values = array(
		'location'              => $location,
		'meter_id'              => $meter_id,
		'vrms_a'                => $vrms_a,
		'vrms_b'                => $vrms_b,
		'vrms_c'                => $vrms_c,
		'vab'                   => $vab,
		'vbc'                   => $vbc,
		'vca'                   => $vca,
		'irms_a'                => $irms_a,
		'irms_b'                => $irms_b,
		'irms_c'                => $irms_c,
		'freq'                  => $freq,
		'pf'                    => $pf,
		'watt'                  => $watt,
		'va'                    => $va,
		'var'                   => $var,
		'wh_del'                => $wh_del,
		'wh_rec'                => $wh_rec,
		'wh_net'                => $wh_net,
		'wh_total'              => $wh_total,
		'varh_neg'              => $varh_neg,
		'varh_pos'              => $varh_pos,
		'varh_net'              => $varh_net,
		'varh_total'            => $varh_total,
		'vah_total'             => $vah_total,
		'max_rec_kw_dmd'        => $max_rec_kw_dmd,
		'max_rec_kw_dmd_time'   => $max_rec_kw_dmd_time,
		'max_del_kw_dmd'        => $max_del_kw_dmd,
		'max_del_kw_dmd_time'   => $max_del_kw_dmd_time,
		'max_pos_kvar_dmd'      => $max_pos_kvar_dmd,
		'max_pos_kvar_dmd_time' => $max_pos_kvar_dmd_time,
		'max_neg_kvar_dmd'      => $max_neg_kvar_dmd,
		'max_neg_kvar_dmd_time' => $max_neg_kvar_dmd_time,
		'v_ph_angle_a'          => $v_ph_angle_a,
		'v_ph_angle_b'          => $v_ph_angle_b,
		'v_ph_angle_c'          => $v_ph_angle_c,
		'i_ph_angle_a'          => $i_ph_angle_a,
		'i_ph_angle_b'          => $i_ph_angle_b,
		'i_ph_angle_c'          => $i_ph_angle_c,
		'mac_addr'              => $mac_addr,
		'soft_rev'              => $soft_rev,
		'relay_status'          => $relay_status,
		/* datetime MUST stay last: the UPDATE assignments below compare against
		   the stored datetime, so it may only change after every other column. */
		'datetime'              => $datetime,
	);

	$live_columns = array();
	$live_inserts = array();
	$live_updates = array();
	foreach ($live_values as $column => $value) {
		$live_columns[] = "`$column`";
		$live_inserts[] = ($value === '' && substr($column, -5) === '_time') ? "NULL" : "'$value'";
		$live_updates[] = "`$column` = IF(VALUES(`datetime`) >= `datetime`, VALUES(`$column`), `$column`)";
	}

	$sql_live = "INSERT INTO live_meter_data (" . implode(',', $live_columns) . ")
				 VALUES (" . implode(',', $live_inserts) . ")
				 ON DUPLICATE KEY UPDATE " . implode(",\n\t\t\t\t ", $live_updates);

	if (mysqli_query($conn, $sql_live)) {
		//echo "UPSERT";
	} else {
		echo "Error: " . $sql_live . "<br>" . mysqli_error($conn);
	}

				/*UPDATE LOCATION DETAILS*/
		        $sql_location_details_update = "UPDATE meter_site
                       SET last_log_update = '$datetime' 
                    WHERE site_code = '$location'";

				if (mysqli_query($conn, $sql_location_details_update)) {
				/*echo "UPDATE";*/
				} else {
				echo "Error: " . $sql_location_details_update . "<br>" . mysqli_error($conn);
				}

	//RETURN DATETIME
    $server_time=date('Y-m-d H:i:s');
    echo "OK, $server_time";
	

	
?>