<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');
	/*SPREADSHEET*/	
		
	class Report_action extends CI_Controller {
	
	public function __construct() 
	{
	parent::__construct();
	$this->load->model('Report_model');
	$this->load->helper('url_helper');
	$this->load->library('session');
	$this->load->helper('html');
	$this->load->helper('date');
	}	
	
	public function distinct_meter_physical_location()
	{
	$this->load->helper('form');
	$this->load->library('form_validation');
	$business_entity = $this->input->post('business_entity');
	$this->load->library('report_exports');
	if (!$this->report_exports->allow_site_selection($business_entity)) { return; }
	/*QUERY METER LIST BY LOCATION*/
	$meter_list = $this->Report_model->get_physical_location_meter_list($business_entity);
	?>

   <div class="col-md-2"> 
  
                    <div class="form-group">
                    <label>Location</label>
                    <select class="form-control" id="meter_physical_location" name="meter_physical_location">
                    <option value="All" selected>All</option>
					<?php
                    foreach ($meter_list as $meter_col): 
                    $physical_location = $meter_col['physical_location'];
                    ?>
                    <option value="<?php echo htmlspecialchars((string) $physical_location, ENT_QUOTES, 'UTF-8');?>"><?php echo htmlspecialchars((string) $physical_location, ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php
                    endforeach;
                    ?>
                    </select>
                    </div>
  </div>
  
    <?php
	}
	
	public function select_location_meter_list()
	{
	$this->load->helper('form');
	$this->load->library('form_validation');
	$location_id = $this->input->post('location_id');
	/*QUERY METER LIST BY LOCATION*/
	$this->load->library('report_exports');
	if (!$this->report_exports->allow_site_selection($location_id)) { return; }
	$meter_list = $this->Report_model->get_location_meter_list($location_id);
	?>
    <label>Meter</label><br />
    <input type="text" class="form-control" id="meter" name="meter" list="meter_list" size="20" autocomplete="off"> 
    <datalist id="meter_list">
    <?php
    foreach ($meter_list as $meter_col): 
    $meter_id = $meter_col['meter_id'];
   	$client_name = $meter_col['customer_name'];
	//$other_description = $meter_col['other_description'];
    ?>
    <option value="<?php echo htmlspecialchars((string) $meter_id, ENT_QUOTES, 'UTF-8');?>"><?php echo htmlspecialchars("$client_name - $meter_id", ENT_QUOTES, 'UTF-8'); ?></option>
    <?php
    endforeach;
    ?>
    </datalist>
  
    <?php
	}
	
	public function get_building_list()
	{

	$this->load->helper('form');
	$this->load->library('form_validation');
	$location_id = $this->input->post('location_id');
	/*QUERY METER LIST BY LOCATION*/
	$this->load->library('report_exports');
	if (!$this->report_exports->allow_site_selection($location_id)) { return; }
	$meter_list = $this->Report_model->get_building_list($location_id);
	?>
    <select class="form-control" id="building_list" name="building_list">
    <option value="All" selected="selected" title="Default/One Building Only">All</option>
	<?php
    foreach ($meter_list as $meter_col): 
    $building_name = $meter_col['building_name'];
    $_building_description = $meter_col['building_description'];
	
	if($_building_description == ''){
    	$building_description = "" ;
	}else{
    	$building_description = " | $_building_description" ;
	}
	
	if($building_name == ''){
    ?>
    
    <?php
	}else{
    ?>
    <option value="<?php echo htmlspecialchars((string) $building_name, ENT_QUOTES, 'UTF-8');?>"><?php echo htmlspecialchars($building_name.$building_description, ENT_QUOTES, 'UTF-8'); ?></option>
    <?php
	}
    endforeach;
    ?>
    </datalist>
  
    <?php
	}
	
	/*GENERATING REPORT LOGS*/
	/*RAW DATA*/
	public function meter_logs_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('raw', FALSE);
	}
	public function meter_fifteen_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('fifteen', FALSE);
	}
	public function meter_hourly_demand_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('hourly_demand', FALSE);
	}
	public function meter_hourly_consumption_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('hourly', FALSE);
	}
	public function meter_daily_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('daily', FALSE);
	}
	public function meter_location_report_post()
	{
		$this->output->parse_exec_vars = FALSE;
		$this->output->set_header('Cache-Control: private, no-store, max-age=0')
			->set_header('Referrer-Policy: no-referrer')->set_content_type('text/html', 'utf-8');
		$this->output->enable_profiler(FALSE);
		if ($this->input->method(TRUE) !== 'GET') {
			$this->output->set_header('Allow: GET')->set_status_header(405)
				->set_output('<div role="alert">GET required.</div>');
			return;
		}
		$this->load->library('location_report');
		$identity = $this->location_report->identity($this->session);
		if ($identity === NULL) {
			$this->output->set_status_header(401)->set_output('<div role="alert">Please sign in again.</div>');
			return;
		}
		try {
			$query = $this->input->get(NULL, FALSE);
			$request = $this->location_report->parse(is_array($query) ? $query : array());
			$this->load->model('report_download_model');
			$site = $this->report_download_model->authorized_site(
				$identity['id'], $identity['role'], $request['site']);
			if ($site === NULL) {
				$this->output->set_status_header(403)->set_output('<div role="alert">Report access denied.</div>');
				return;
			}
			$records = $this->Report_model->meter_location_report_query_procedure_limit(
				$site['site_code'], $request['from'], $request['to'],
				$request['meter_role'], $request['sap_info'], $request['building']);
			if (!$records) {
				$this->output->set_output('<div align="center">No Result Found</div>');
				return;
			}
			$rows = $this->location_report->rows($records);
			$token = $this->location_report->register($this->session, $request, $identity);
			$url = site_url('report_download/index/'.$token);
			$this->output->set_output($this->location_report->preview($site, $rows, $request, $url));
		} catch (InvalidArgumentException $error) {
			$this->output->set_status_header(400)
				->set_output('<div role="alert">Choose a site, valid dates and report filters.</div>');
		} catch (LengthException $error) {
			$this->output->set_status_header(422)
				->set_output('<div role="alert">Report exceeds 5000 meters. Choose a building filter.</div>');
		} catch (Throwable $error) {
			log_message('error', 'Protected Location report preview failed.');
			$this->output->set_status_header(503)
				->set_output('<div role="alert">Unable to generate the report. Please try again later.</div>');
		}
	}
	/*
	METER REPORT PER CUT OFF SAP FORMAT
	OLD VERSION
	*/
	public function meter_location_sap_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('sap_legacy', FALSE);
	}
	public function meter_location_sap_report_download()
	{
		show_error('Generate the report again to obtain a protected download link.', 403);
	}
	public function meter_location_sap_report_post_new()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('sap', FALSE);
	}
	public function meter_abp_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('abp', FALSE);
	}
	public function meter_abp_report_download()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('abp', TRUE);
	}
	public function meter_location_sap_list_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('master', FALSE);
	}
	public function view_offline_meters()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('offline_meters', FALSE);
	}
	public function download_offline_meters()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('offline_meters', TRUE);
	}
	public function view_offline_gateway()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('offline_gateways', FALSE);
	}
	public function download_offline_gateway()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('offline_gateways', TRUE);
	}
	public function meter_list_per_location_report_post()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('meters', FALSE);
	}
	public function meter_list_per_location_report_download()
	{
		$this->load->library('report_exports');
		$this->report_exports->respond('meters', TRUE);
	}
	public function meter_info()
	{
		if($this->session->userdata('currently_logged_in_as')!=''){
		
	
	$meter_id = $this->input->post('meter_id');
	
	if($meter_id!=''){
	
	$data['meter_info']=$this->Report_model->get_selected_meter($meter_id);

	$client_name = $data['meter_info']['customer_name'];
	$measuring_point = $data['meter_info']['measuring_point'];

	$created_by = $data['meter_info']['created_by'];
	$date_created = $data['meter_info']['date_created'];
	$modified_by = $data['meter_info']['modified_by'];
	$date_modified = $data['meter_info']['date_modified'];

	$meter_site_id = $this->input->post('site_id');

	$rtu_sn_number_id = $data['meter_info']['rtu_sn_number_id'];
	$rtu_sn_number = $data['meter_info']['rtu_sn_number'];
	$meter_name = $data['meter_info']['meter_name'];
	$meter_model = $data['meter_info']['meter_model'];
	$meter_model_id = $data['meter_info']['meter_model_id'];
	$meter_config_file = $data['meter_info']['meter_config_file'];
	$meter_type = $data['meter_info']['meter_type'];
	$meter_multiplier = $data['meter_info']['meter_multiplier'];
	$meter_status = $data['meter_info']['meter_status'];
	$meter_role = $data['meter_info']['meter_role'];
	$meter_name_addressable = $data['meter_info']['meter_name_addressable'];
	$meter_default_name = $data['meter_info']['meter_default_name'];
	$physical_location = $data['meter_info']['physical_location'];
	$meter_list_src = $data['meter_info']['meter_list_src'];
	$siteid = $meter_site_id;

	?>
    <div class="col-md-2">
        
    </div>
    <div class="col-md-8">
    <div class="panel panel-default" style="overflow:hidden; padding:10px">
    
	<div class="panel-title" style="background-color:#1b755c; color:#FFF; padding:20px; border-radius:7px;">Meter Information</div>
    
	<?php

		$company_no = $data['meter_info']['company_no'];
		$building = $data['meter_info']['building'];
		$building_description = $data['meter_info']['building_description'];
		$land = $data['meter_info']['land'];
		$land_description = $data['meter_info']['land_description'];
		$meter_site_name = $data['meter_info']['meter_site_name'];

		$rental_object = $data['meter_info']['rental_object'];
		$rental_object_name = $data['meter_info']['rental_object_name'];
		$usage_type = $data['meter_info']['usage_type'];
		$ro_valid_from = $data['meter_info']['ro_valid_from'];

		$ro_valid_to = $data['meter_info']['ro_valid_to'];
		$contract_number = $data['meter_info']['contract_number'];
		$customer_name = $data['meter_info']['customer_name'];
		$meter_characteristic = $data['meter_info']['meter_characteristic'];
	
		$measuring_point = $data['meter_info']['measuring_point'];
		$measuring_point_description = $data['meter_info']['measuring_point_description'];
		$measurement_sequence = $data['meter_info']['measurement_sequence'];
		$measurement_separator = $data['meter_info']['measurement_separator'];

		$meter_reading_date = $data['meter_info']['meter_reading_date'];
		$measurement_separator = $data['meter_info']['measurement_separator'];
		$participation_group = $data['meter_info']['participation_group'];
		
		$creation_date = $data['meter_info']['creation_date'];
		$CREATION_BY = $data['meter_info']['creation_by'];
		$last_change_on = $data['meter_info']['last_change_on'];
		$last_change_by = $data['meter_info']['last_change_by'];
		$business_entity = $data['meter_info']['business_entity'];
	
	?>
	<div class="row">    
    <div class="col-md-12">    
    <div align="right">
	<?php
    echo "<br><button type='close' name='close' onclick='myFunction()' class='btn btn-primary' value=''>Close</button>"
    ?>
    </div>
    
    <h4>METER DESCRIPTION : <?=$meter_name;?></h4>
    <h6>GATEWAY SERIAL NUMBER: <?=$rtu_sn_number;?></h6>
    <h6>ALTERNATE ADDRESS : <?=$meter_default_name;?></h6>
    <h6>CONFIGURATION FILE : <?=$meter_config_file;?></h6>
    <h6>LOCATION : <?=$physical_location;?></h6>
    <h6>TYPE : <?=$meter_type;?></h6>
    <h6>ROLE : <?=$meter_role;?></h6>
	
    </div>
    </div>
    <div class="row">    
    <div class="col-md-6">
    
    <h6>COMPANY CODE : <?=$company_no;?></h6>
    <h6>BUSINESS ENTITY : <?=$business_entity;?></h6>
    <h6>BUILDING : <?=$building;?></h6>    
    <h6>BUILDING DESCRIPTION : <?=$building_description;?></h6>
    <h6>LAND : <?=$land;?></h6>
    <h6>LAND DESCRIPTION : <?=$land_description;?></h6>
    <h6>RENTAL OBJECT NO : <?=$rental_object;?></h6>
    <h6>RENTAL OBJECT NAME : <?=$rental_object_name;?></h6>
    <h6>USAGE TYPE : <?=$usage_type;?></h6>
    <h6>RO VALID FROM : <?=$ro_valid_from;?></h6>
    <h6>RO VALID TO : <?=$ro_valid_to;?></h6>
    <h6>CONTRACT NUMBER : <?=$contract_number;?></h6>
   
    </div>
    <div class="col-md-6">
     <h6>CONTRACT NAME : <?=$customer_name;?></h6>
    <h6>METER CHARACTERISTIC : <?=$meter_characteristic;?></h6>
    <h6>MEASPONT : <?=$measuring_point;?></h6>
    <h6>MEASUREMENT SEQUENCE : <?=$measurement_sequence;?></h6>
    <h6>MEASUREMENT SEPARATOR : <?=$measurement_separator;?></h6>
    <h6>METER MULTIPLIER : <?=$meter_multiplier;?></h6>
    <h6>METER STATUS : <?=$meter_status;?></h6>
    <h6>PARTICIPATION GROUP : <?=$participation_group;?></h6>
    <h6>CREATION DATE : <?=$creation_date;?></h6>
    <h6>CREATION BY : <?=$CREATION_BY;?></h6>
    <h6>LAST CHANGE ON : <?=$last_change_on;?></h6>
    <h6>LAST CHANGE BY : <?=$last_change_by;?></h6>    
    </div>
    </div>
    
    </div>
    </div>
    <div class="col-md-2">
  
    </div>
    <?php
	}
	else{
	}
	
	
		}
		else{
		}
	}

}
