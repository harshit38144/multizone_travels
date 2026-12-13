<!-- jQuery -->
<script src="plugins/jquery/jquery.min.js"></script>
<!-- jQuery UI 1.11.4 -->
<script src="plugins/jquery-ui/jquery-ui.min.js"></script>
<!-- Resolve conflict in jQuery UI tooltip with Bootstrap tooltip -->
<script>
  $.widget.bridge('uibutton', $.ui.button)
</script>
<!-- Bootstrap 4 -->
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- ChartJS -->
<script src="plugins/chart.js/Chart.min.js"></script>
<!-- Sparkline -->
<script src="plugins/sparklines/sparkline.js"></script>
<!-- JQVMap -->
<script src="plugins/jqvmap/jquery.vmap.min.js"></script>
<script src="plugins/jqvmap/maps/jquery.vmap.usa.js"></script>
<!-- jQuery Knob Chart -->
<script src="plugins/jquery-knob/jquery.knob.min.js"></script>
<!-- daterangepicker -->
<script src="plugins/moment/moment.min.js"></script>
<script src="plugins/daterangepicker/daterangepicker.js"></script>
<!-- Tempusdominus Bootstrap 4 -->
<script src="plugins/tempusdominus-bootstrap-4/js/tempusdominus-bootstrap-4.min.js"></script>
<!-- Summernote -->
<script src="plugins/summernote/summernote-bs4.min.js"></script>
<!-- overlayScrollbars -->
<script src="plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js"></script>
<!-- AdminLTE App -->
<script src="dist/js/adminlte.js"></script>
<?php
$adminFooterPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($adminFooterPage === 'dashboard.php') :
?>
<!-- AdminLTE dashboard demo (dashboard page only) -->
<script src="dist/js/pages/dashboard.js"></script>
<?php endif; ?>
<!-- AdminLTE for demo purposes -->
<script src="dist/js/demo.js"></script>
<!-- Theme force (after page styles) so dark mode wins over hardcoded light CSS -->
<link rel="stylesheet" href="custom/theme-force.css">
<!-- Custom JS -->
<script src="custom/custom-js.js?v=4"></script>
<script src="mail/assets/mail_queue_status.js?v=2"></script>
<script src="custom/theme.js"></script>
<?php
if (!function_exists('mz_is_tab_shell')) {
  require_once __DIR__ . '/mz_embed.php';
}
if (mz_is_tab_shell()) :
?>
<link rel="stylesheet" href="custom/tabs.css?v=11">
<script src="custom/tabs.js?v=11"></script>
<?php elseif (!mz_is_embed_request()) : ?>
<script src="custom/tabs.js?v=11"></script>
<?php endif; ?>

<!-- DataTables -->
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>
<script src="ckeditor/ckeditor.js"></script>