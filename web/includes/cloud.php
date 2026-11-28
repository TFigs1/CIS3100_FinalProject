<?php
/** Cloud Run metadata identity and private GCS media access. No account keys. */
function cloudMode(): bool {return getenv('ENV_MODE')==='gcp';}
function metadataValue(string $path): string {
    $ctx=stream_context_create(['http'=>['header'=>"Metadata-Flavor: Google\r\n",'timeout'=>5,'follow_location'=>0]]);
    $value=@file_get_contents('http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/'.$path,false,$ctx);
    if($value===false||trim($value)==='')throw new RuntimeException('Cloud service identity unavailable');
    return trim($value);
}
function cloudAccessToken(): string {
    static $token=null;
    if($token===null){$data=json_decode(metadataValue('token'),true);$token=$data['access_token']??null;if(!is_string($token)||$token==='')throw new RuntimeException('Cloud access token unavailable');}
    return $token;
}
function responseCode(array $headers): int {
    foreach($headers as $header)if(preg_match('/^HTTP\/\S+\s+(\d{3})/',$header,$m))return (int)$m[1];
    return 0;
}
function cloudBucket(): string {
    $bucket=getenv('GCS_BUCKET')?:'';
    if(!preg_match('/^[a-z0-9][a-z0-9._-]{1,220}[a-z0-9]$/D',$bucket))throw new RuntimeException('Storage bucket is not configured');
    return $bucket;
}
function cloudObjectName(string $id,bool $preview=false): string {
    if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id))throw new InvalidArgumentException('Invalid asset ID');
    return $preview?'previews/'.$id.'.jpg':'uploads/'.$id;
}
function cloudUpload(string $id,string $source,string $mime): void {
    $url='https://storage.googleapis.com/upload/storage/v1/b/'.rawurlencode(cloudBucket()).'/o?'.http_build_query(['uploadType'=>'media','name'=>cloudObjectName($id),'ifGenerationMatch'=>0],'','&',PHP_QUERY_RFC3986);
    $bytes=file_get_contents($source);if($bytes===false||strlen($bytes)>20*1024*1024)throw new RuntimeException('File read failed');
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>'Authorization: Bearer '.cloudAccessToken()."\r\nContent-Type: $mime\r\nContent-Length: ".strlen($bytes)."\r\n",'content'=>$bytes,'timeout'=>60,'ignore_errors'=>true,'follow_location'=>0]]);
    $response=@file_get_contents($url,false,$ctx);
    $code=responseCode($http_response_header??[]);
    if($response===false||$code<200||$code>=300)throw new RuntimeException('Cloud storage upload failed');
}
function cloudMediaStream(string $id,bool $preview=false,?string $generation=null) {
    $url='https://storage.googleapis.com/storage/v1/b/'.rawurlencode(cloudBucket()).'/o/'.rawurlencode(cloudObjectName($id,$preview)).'?alt=media';
    if(!$preview&&$generation!==null){if(!ctype_digit($generation))throw new RuntimeException('Invalid generation');$url.='&generation='.rawurlencode($generation);}
    $ctx=stream_context_create(['http'=>['header'=>'Authorization: Bearer '.cloudAccessToken()."\r\n",'timeout'=>60,'ignore_errors'=>true,'follow_location'=>0]]);
    $stream=@fopen($url,'rb',false,$ctx);if(!$stream)return false;
    $headers=stream_get_meta_data($stream)['wrapper_data']??[];
    if(responseCode($headers)!==200){fclose($stream);return false;}
    return $stream;
}
function cloudWorkerRequest(array $payload): array {
    $service=rtrim(getenv('WORKER_URL')?:'','/');
    if(!preg_match('~^https://[a-z0-9-]+(?:\.[a-z0-9-]+)*\.run\.app$~D',$service))throw new RuntimeException('Cloud worker URL unavailable');
    $token=metadataValue('identity?audience='.rawurlencode($service));
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>'Authorization: Bearer '.$token."\r\nContent-Type: application/json\r\n",'content'=>json_encode($payload,JSON_INVALID_UTF8_SUBSTITUTE),'timeout'=>120,'ignore_errors'=>true,'follow_location'=>0]]);
    $raw=@file_get_contents($service.'/embed',false,$ctx);
    return $raw!==false?(json_decode($raw,true)??[]):[];
}

/** Read metadata for the immutable original; no file bytes or AI calls. */
function cloudOriginalInfo(string $id): ?array {
    $url='https://storage.googleapis.com/storage/v1/b/'.rawurlencode(cloudBucket()).'/o/'.rawurlencode(cloudObjectName($id)).'?fields=generation,size';
    $ctx=stream_context_create(['http'=>['header'=>'Authorization: Bearer '.cloudAccessToken()."\r\n",'timeout'=>15,'ignore_errors'=>true,'follow_location'=>0]]);
    $raw=@file_get_contents($url,false,$ctx);$status=responseCode($http_response_header??[]);
    if($status===404)return null;
    if($raw===false||$status!==200)throw new RuntimeException('Cloud object metadata unavailable');
    $info=json_decode($raw,true);$generation=$info['generation']??null;$size=$info['size']??null;
    if(!is_string($generation)||!preg_match('/^[1-9][0-9]{0,19}$/D',$generation)||!is_string($size)||!ctype_digit($size))throw new RuntimeException('Invalid cloud object metadata');
    return ['generation'=>$generation,'size'=>(int)$size];
}

function cloudPublishRetry(string $id,string $generation): void {
    $project=getenv('GOOGLE_CLOUD_PROJECT')?:'';$topic=getenv('PUBSUB_TOPIC')?:'';
    if(!preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/D',$project)||!preg_match('/^[a-zA-Z][a-zA-Z0-9._~+%-]{2,254}$/D',$topic))throw new RuntimeException('Retry topic is not configured');
    $url='https://pubsub.googleapis.com/v1/projects/'.rawurlencode($project).'/topics/'.rawurlencode($topic).':publish';
    $payload=['messages'=>[['attributes'=>['eventType'=>'OBJECT_FINALIZE','bucketId'=>cloudBucket(),'objectId'=>cloudObjectName($id),'objectGeneration'=>$generation,'source'=>'studiovault-retry']]]];
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>'Authorization: Bearer '.cloudAccessToken()."\r\nContent-Type: application/json\r\n",'content'=>json_encode($payload),'timeout'=>15,'ignore_errors'=>true,'follow_location'=>0]]);
    $raw=@file_get_contents($url,false,$ctx);$code=responseCode($http_response_header??[]);$result=$raw!==false?json_decode($raw,true):null;
    if($code!==200||empty($result['messageIds']))throw new RuntimeException('Retry publish could not be confirmed');
}
