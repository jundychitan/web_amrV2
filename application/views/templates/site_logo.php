<?php defined('BASEPATH') OR exit('No direct script access allowed');
// Optional customer logo, shown only on servers where this image has been installed.
// site-logo.png is deliberately not in the repository, so each server keeps its own.
$site_logo = 'templates/layouts/images/site-logo.png';
$site_logo_file = (defined('FCPATH') ? FCPATH : dirname(APPPATH).'/').$site_logo;
if (is_file($site_logo_file)): ?>
<img class="site-logo" src="<?php echo base_url().$site_logo.'?v='.filemtime($site_logo_file); ?>" alt="" style="<?php echo $site_logo_style; ?>">
<?php endif; ?>
