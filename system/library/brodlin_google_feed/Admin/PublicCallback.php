<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Admin;
use Brodlin\GoogleFeed\Core\PrivateState;
use Brodlin\GoogleFeed\I18n\Messages;
use Brodlin\GoogleFeed\Api\OAuth;
use Brodlin\GoogleFeed\Api\Credentials;
use Brodlin\GoogleFeed\Api\Http;

final class PublicCallback {
    public static function handle(object $native): void {
        $m=Messages::language('en-gb');
        $native->response->addHeader('Cache-Control: no-store, private');$native->response->addHeader('Pragma: no-cache');
        $native->response->addHeader('Referrer-Policy: no-referrer');$native->response->addHeader('X-Robots-Tag: noindex, nofollow');
        $native->response->addHeader('Content-Type: text/plain; charset=UTF-8');
        try {
            foreach(['profile_id','state','code'] as $key)if(!is_string($native->request->get[$key]??null)||$native->request->get[$key]==='')throw new \RuntimeException('invalid_oauth_callback');
            $id=$native->request->get['profile_id'];$state=new PrivateState(Hub::stateDirectory(),Hub::root());
            (new OAuth(new Http(),new Credentials($state,Hub::stateDirectory().'/key'),$state))->completeCallback(
                $id,$native->request->get['state'],$native->request->get['code']);
            $native->response->setOutput($m['authorized']);
        }catch(\Throwable $error) {
            $native->response->addHeader('HTTP/1.1 400 Bad Request');$native->response->setOutput(Messages::error($m,$error->getMessage()));
        }
    }
}
