<?php
class ControllerExtensionFeedBrodlinGoogleFeed extends Controller {
    public function index() {$this->response->addHeader('HTTP/1.1 403 Forbidden');$this->response->setOutput('');}
    public function oauth() {
        require_once DIR_SYSTEM.'library/brodlin_google_feed/bootstrap.php';
        \Brodlin\GoogleFeed\Admin\PublicCallback::handle($this);
    }
}
