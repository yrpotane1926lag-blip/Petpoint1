<?php
function sendPetPointMail(string $to,string $subject,string $body,?string $replyTo=null): bool {
 $id=getenv('PETPOINT_GOOGLE_CLIENT_ID')?:''; $secret=getenv('PETPOINT_GOOGLE_CLIENT_SECRET')?:''; $refresh=getenv('PETPOINT_GMAIL_REFRESH_TOKEN')?:'';
 if(!$id||!$secret||!$refresh){error_log('[PetPoint mail] Gmail API OAuth variables are missing.');return false;}
 $ctx=static function(string $url,array $headers,string $content): array|false { $c=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$content,'timeout'=>15,'ignore_errors'=>true],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);$r=@file_get_contents($url,false,$c);$s=$http_response_header[0]??'';preg_match('/\s(\d{3})\s/',$s,$m);return is_string($r)&&((int)($m[1]??0))<300&&((int)($m[1]??0))>=200?(json_decode($r,true)?:[]):false;};
 $t=$ctx('https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['client_id'=>$id,'client_secret'=>$secret,'refresh_token'=>$refresh,'grant_type'=>'refresh_token']));
 if(!$t||empty($t['access_token'])){error_log('[PetPoint mail] Gmail OAuth refresh failed.');return false;}
 $h=['To: '.$to,'Subject: '.mb_encode_mimeheader($subject,'UTF-8'),'MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8'];if($replyTo)$h[]='Reply-To: '.$replyTo;
 $raw=rtrim(strtr(base64_encode(implode("\r\n",$h)."\r\n\r\n".$body),'+/','-_'),'=');$sent=$ctx('https://gmail.googleapis.com/gmail/v1/users/me/messages/send',['Authorization: Bearer '.$t['access_token'],'Content-Type: application/json'],json_encode(['raw'=>$raw]));
 if(!$sent)error_log('[PetPoint mail] Gmail API rejected the send request.');return(bool)$sent;
}
?>
