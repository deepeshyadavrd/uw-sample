<?php
class ControllerExtensionFeedBrodlinGoogleFeed extends Controller {
    private function module() {
        require_once DIR_SYSTEM.'library/brodlin_google_feed/bootstrap.php';
        return new \Brodlin\GoogleFeed\Admin\Hub($this,3);
    }
    public function index() {$this->module()->index();}
    public function install() {$this->module()->install();}
    public function uninstall() {$this->module()->uninstall();}
}
