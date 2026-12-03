<nav class="navbar navbar-default navbar-fixed-top">
<div class="container">
<div class="navbar-header">
<button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#navbar" aria-expanded="false" aria-controls="navbar"> 
<span class="sr-only">Toggle navigation</span>
<span class="icon-bar"></span>
<span class="icon-bar"></span>
<span class="icon-bar"></span>
</button>
<a class="navbar-brand navbar-brand-style" href="#">
<div align="center">
<img src="<?php echo base_url(); ?>templates/layouts/images/logo-navs.png" alt="" style="width:70px;">
<?php $site_logo_style = 'height:56px; margin-left:8px;'; include APPPATH.'views/templates/site_logo.php'; ?>
<br />
<!--<b>Primark</b>-->
</div>
 
</a>
</div>
<div id="navbar" class="navbar-collapse collapse">
<ul class="nav navbar-nav">
<li class="dropdown">
<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">Maintenance<span class="caret"></span></a>
<ul class="dropdown-menu">
<li><a href="<?php echo base_url(); ?>index.php/admin/site_management">Site Management</a></li>
<li role="separator" class="divider"></li> 
<li><a href="<?php echo base_url(); ?>index.php/admin/rtu_management">Gateway Management</a></li>
<li role="separator" class="divider"></li> 
<li><a href="<?php echo base_url(); ?>index.php/admin/gateway_upload">Gateway Upload</a></li>
<li role="separator" class="divider"></li>

<li><a href="<?php echo base_url(); ?>index.php/admin/meter_model_management">Meter Model Management</a></li>
<li role="separator" class="divider"></li> 
<li><a href="<?php echo base_url(); ?>index.php/admin/meter_upload">Meter Upload</a></li>
<li role="separator" class="divider"></li>
<li><a href="<?php echo base_url(); ?>index.php/admin/user_management">User Management</a></li>
<li role="separator" class="divider"></li> 
</ul>
</li>
<li class="dropdown">
 <a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">Reports<span class="caret"></span></a>
<ul class="dropdown-menu">
<li><a href="<?php echo base_url(); ?>index.php/admin/meter_logs">Raw Data</a></li>
<li role="separator" class="divider"></li> 

<li><a href="<?php echo base_url(); ?>index.php/admin/report_kw_demand">KW Demand</a></li>
<li role="separator" class="divider"></li> 

<li><a href="<?php echo base_url(); ?>index.php/admin/report_kwh_consumption">KWh Consumption</a></li>
<li role="separator" class="divider"></li> 

<li><a href="<?php echo base_url(); ?>index.php/admin/meter_location_report">Location</a></li>
<li role="separator" class="divider"></li> 
<li><a href="<?php echo base_url(); ?>index.php/admin/meter_location_sap_report">SAP</a></li>
<li role="separator" class="divider"></li> 
<li><a href="<?php echo base_url(); ?>index.php/admin/meter_sap_list" title="Meter List SAP Master List/ Per Physical Location">Meter List</a></li>
<li role="separator" class="divider"></li> 
<li><a href="<?php echo base_url(); ?>index.php/admin/meter_abp_report">As Built Plan</a></li>
<li role="separator" class="divider"></li> 
</ul>
</li>
<li class="dropdown">
	<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">Hi <?=$_SESSION['user_name'];?>!&nbsp;&nbsp;<span style="color:red; font-weight:bold; font-size:18px">|</span>&nbsp;&nbsp;<span class="glyphicon glyphicon-cog"></span>&nbsp;<!--<span class="caret"></span>--></a>
    <ul class="dropdown-menu"> 
    <li><a href="<?php echo base_url(); ?>index.php/admin/account_settings">Account Settings</a></li>
    <li role="separator" class="divider"></li>   
    <li><a href="<?php echo base_url()."index.php/Login/logout"; ?>">Logout</a></li>
    <li role="separator" class="divider"></li>
    </ul>
</li>
</ul>
</div><!--/.nav-collapse -->
</div>
</nav>
<br />
<br />
<br />
<br /><br />
