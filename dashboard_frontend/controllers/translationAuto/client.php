<?php
namespace S4C\TranslationAuto;
require_once __DIR__ . '/policy.php';

class ApiError extends \RuntimeException
{
    public $retryable;
    public $retryAfter;
    public $diagnostics;
    public function __construct($code, $retryable = false, $retryAfter = 0, array $diagnostics = []) {
        parent::__construct($code); $this->retryable=$retryable; $this->retryAfter=max(0,(int)$retryAfter);
        $this->diagnostics=$diagnostics;
    }
}

/* Private server diagnostics only. Never serialize exceptions, traces, SQL or remote bodies. */
function logFailure($stage,\Throwable $error,array $context=[]) {
    try {
        $known=explode(' ','api_transport https_required time_budget response_size_exceeded invalid_gateway_response '.
            'context_token_budget_exceeded missing_session_access_token missing_dedicated_access_token session_token_expired dedicated_token_expired '.
            'dedicated_auth_unavailable dedicated_auth_invalid_response invalid_dedicated_auth_configuration '.
            'session_authentication_required session_token_unavailable session_save_failed invalid_sso_configuration invalid_token_response '.
            'worker_launcher_unavailable worker_php_binary_unavailable worker_launch_failed invalid_worker_context invalid_worker_launch '.
            'manual_translation_start_failed authenticated_manual_launch_required worker_lock_lost worker_interrupted database_fetch_failed '.
            'dashboard_configuration_missing invalid_translation_boolean invalid_translation_auth_mode invalid_translation_endpoint '.
            'invalid_translation_glossary invalid_translation_limit inconsistent_translation_limits invalid_translation_configuration invalid_translation_api_url '.
            'invalid_completion invalid_output_json invalid_output_ids missing_output_ids item_token_budget_exceeded '.
            'invalid_request request_too_large invalid_languages automatic_translation_disabled_or_invalid_action invalid_retry_ids worker_running run_reserved');
        $code=$error->getMessage();
        if(!in_array($code,$known,true) && !preg_match('/^(?:api|token|dedicated_auth)_http_[0-9]{1,3}$/D',$code))$code='unexpected_error';
        $record=['timestamp'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
            'event'=>'failure','stage'=>$stage,'error'=>$code,'exception'=>get_class($error),
            'exception_code'=>(int)$error->getCode(),'file'=>basename($error->getFile()),'line'=>$error->getLine(),
            'pid'=>getmypid(),'sapi'=>PHP_SAPI,'php_version'=>PHP_VERSION];
        foreach(['run_id','batch','language','item_count','requested_by','auth_mode','action','finish_reason'] as $key)
            if(isset($context[$key]) && is_scalar($context[$key]))$record[$key]=is_string($context[$key])?substr($context[$key],0,128):$context[$key];
        if($error instanceof ApiError){
            $record['retryable']=$error->retryable;
        }
        if($error instanceof ApiError || $error instanceof CompletionError){
            foreach(['failure_type','host','http_status','curl_errno','curl_error','timeout_seconds','elapsed_seconds',
                'dns_seconds','connect_seconds','response_bytes','response_limit_bytes','json_error','oauth_error',
                'validation_reason','expected_count','received_count','item_index','received_type','missing_count','completion_bytes','content_format',
                'budget_scope','configured_timeout_seconds','request_budget_seconds','run_remaining_seconds','run_elapsed_seconds',
                'run_budget_seconds','minimum_request_seconds','consecutive_failures'] as $key)
                if(isset($error->diagnostics[$key]) && is_scalar($error->diagnostics[$key]))$record[$key]=$error->diagnostics[$key];
        }
        if($error instanceof \mysqli_sql_exception){
            $record['failure_type']='database';
            $databaseErrors=[1045=>'authentication_failed',1049=>'database_not_found',1054=>'unknown_column',1146=>'table_not_found',
                1205=>'lock_timeout',1213=>'deadlock',2002=>'connection_failed',2006=>'server_gone',2013=>'connection_lost'];
            $record['database_error']=$databaseErrors[(int)$error->getCode()] ?? 'database_failure';
        }
        @error_log('[translation-auto] '.json_encode($record,JSON_UNESCAPED_SLASHES|JSON_PARTIAL_OUTPUT_ON_ERROR));
    } catch(\Throwable $ignored){} // Diagnostics must never change translation or session behaviour.
}

/* Server-to-server only: no SSO bootstrap, browser cookies or refresh-token storage. */
function dedicatedAccessToken(array $config,?callable $transport=null,$timeout=null) {
    $auth=$config['dedicated_auth'] ?? [];
    if(($config['auth_mode'] ?? 'session')!=='dedicated' || !is_array($auth) || !validDedicatedAuth($auth))
        throw new \RuntimeException('invalid_dedicated_auth_configuration');
    $timeout=min(10,$config['timeout_seconds'],$timeout ?? 10);
    if($timeout<=0)throw new ApiError('time_budget',true);
    $form=['grant_type'=>'password','client_id'=>$auth['client_id'],'username'=>$auth['username'],'password'=>$auth['password']];
    if(($auth['client_secret'] ?? '')!=='')$form['client_secret']=$auth['client_secret'];
    // Token-response protection is independent of a small inference output budget.
    $transport=$transport ?: function($url,$headers,$body,$seconds){return Client::http($url,$headers,$body,$seconds);};
    try{$reply=$transport($auth['token_url'],['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],
        http_build_query($form,'','&',PHP_QUERY_RFC3986),$timeout);}
    catch(\Throwable $e){throw new ApiError('dedicated_auth_unavailable',true,0,$e instanceof ApiError?$e->diagnostics:[]);}
    $status=$reply['status'] ?? 0;
    $body=$reply['body'] ?? null;
    $diagnostics=($reply['diagnostics'] ?? [])+['host'=>parse_url($auth['token_url'],PHP_URL_HOST),'http_status'=>(int)$status];
    if(!is_int($status) || $status<200 || $status>=300){
        $oauth=is_string($body)?json_decode($body,true):null;
        // Only standardized OAuth codes are safe; error_description can contain credentials.
        if(is_array($oauth) && in_array($oauth['error'] ?? null,['invalid_client','invalid_grant','unauthorized_client',
            'access_denied','invalid_scope','invalid_request','unsupported_grant_type','temporarily_unavailable','server_error'],true))
            $diagnostics['oauth_error']=$oauth['error'];
        throw new ApiError('dedicated_auth_http_'.(int)$status,$status===429 || $status>=500,0,$diagnostics);
    }
    if(!is_string($body) || strlen($body)>responseByteLimit(settings([])))throw new ApiError('dedicated_auth_invalid_response',false,0,$diagnostics);
    $data=json_decode($body,true);
    $diagnostics['json_error']=json_last_error();
    $duration=is_array($data)?($data['expires_in'] ?? null):null;
    if(!is_array($data) || isset($data['error']) || !validToken($data['access_token'] ?? null) ||
        (!is_int($duration) && (!is_string($duration) || !ctype_digit($duration))) ||
        filter_var($duration,FILTER_VALIDATE_INT)===false || $duration<=0)throw new ApiError('dedicated_auth_invalid_response',false,0,$diagnostics);
    $expires=time()+min(86400,(int)$duration);
    $parts=explode('.',$data['access_token']);
    if(count($parts)===3){
        $claims=json_decode(base64_decode(strtr($parts[1],'-_','+/'),true),true);
        if(is_array($claims) && isset($claims['exp']) && is_numeric($claims['exp']))$expires=min($expires,(int)$claims['exp']);
    }
    if($expires<=time()+5)throw new ApiError('dedicated_auth_invalid_response',false,0,$diagnostics);
    return ['access_token'=>$data['access_token'],'expires_at'=>$expires];
}

class Client
{
    private $config;
    private $transport;
    public function __construct(array $config, ?callable $transport = null) {
        $this->config=$config+settings([]);$config=$this->config;
        if (parse_url($config['api_url'], PHP_URL_SCHEME)!=='https') throw new \InvalidArgumentException('https_required');
        $this->transport=$transport ?: function($url,$headers,$body,$timeout)use($config){
            return self::http($url,$headers,$body,$timeout,
                in_array('Content-Type: application/x-www-form-urlencoded',$headers,true)?null:$config);
        };
    }
    public static function http($url,array $headers,$body,$timeout,?array $config=null){
        $config=$config ?? settings([]);
        if(parse_url($url,PHP_URL_SCHEME)!=='https')throw new ApiError('https_required');
        $curl=curl_init($url);$data='';$retryAfter=0;$limitExceeded=false;
        $bodyLimit=responseByteLimit($config);
        // One timeout covers connection and response; milliseconds preserve fractional run remainders.
        $timeoutMs=$timeout>PHP_INT_MAX/1000?PHP_INT_MAX:max(1,(int)ceil($timeout*1000));
        $protocols=defined('CURLOPT_PROTOCOLS_STR')?[CURLOPT_PROTOCOLS_STR=>'https']:[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS];
        curl_setopt_array($curl,$protocols+[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_TIMEOUT_MS=>$timeoutMs,CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_WRITEFUNCTION=>function($h,$chunk)use(&$data,$bodyLimit,&$limitExceeded){if(strlen($data)>$bodyLimit-strlen($chunk)){$limitExceeded=true;return 0;}$data.=$chunk;return strlen($chunk);},
            CURLOPT_HEADERFUNCTION=>function($h,$header)use(&$retryAfter){if(stripos($header,'Retry-After:')===0){$v=trim(substr($header,12));$retryAfter=ctype_digit($v)?(int)$v:max(0,(int)strtotime($v)-time());}return strlen($header);}]);
        try{
            $ok=curl_exec($curl);$info=curl_getinfo($curl);$errno=curl_errno($curl);
            $diagnostics=['host'=>parse_url($url,PHP_URL_HOST),'http_status'=>(int)$info['http_code'],
                'timeout_seconds'=>$timeoutMs/1000,'elapsed_seconds'=>$info['total_time'],
                'dns_seconds'=>$info['namelookup_time'],'connect_seconds'=>$info['connect_time'],'response_bytes'=>strlen($data)];
            if($ok===false){
                $types=[5=>'dns',6=>'dns',7=>'connection',28=>'timeout',35=>'tls',51=>'tls',58=>'tls',60=>'tls',77=>'tls'];
                $diagnostics+=['curl_errno'=>$errno,'curl_error'=>curl_strerror($errno),
                    'failure_type'=>$limitExceeded?'response_limit':($types[$errno] ?? 'transport')];
                if($limitExceeded)$diagnostics['response_limit_bytes']=$bodyLimit;
                // curl_error() may embed URLs or proxy credentials; use the canonical errno description.
                throw new ApiError('api_transport',true,0,$diagnostics);
            }
            return ['status'=>(int)$info['http_code'],'body'=>$data,'retry_after'=>$retryAfter,'diagnostics'=>$diagnostics];
        }
        // PHP 7 uses a resource; PHP 8 releases the CurlHandle object automatically.
        finally{if(is_resource($curl))curl_close($curl);}
    }
    private function token() {
        $auth=$this->config['auth'] ?? [];
        $token=$auth['access_token'] ?? null;
        $source=$this->config['auth_mode']==='dedicated'?'dedicated':'session';
        if(!validToken($token))throw new ApiError('missing_'.$source.'_access_token');
        if(isset($auth['expires_at']) && (int)$auth['expires_at']<=time()+5)throw new ApiError($source.'_token_expired',true);
        return $token;
    }
    private function renewDedicatedToken($deadline) {
        $remaining=$deadline-translationClock();
        if($remaining<=0)throw new ApiError('time_budget',true);
        $this->config['auth']=dedicatedAccessToken($this->config,$this->transport,$remaining)+['source'=>'dedicated'];
    }
    private function checkHttp(array $reply,$prefix) {
        $status=$reply['status'];
        if($status<200 || $status>=300) throw new ApiError($prefix.'_http_'.$status,
            $status===429 || $status>=500,$reply['retry_after'] ?? 0,($reply['diagnostics'] ?? [])+['http_status'=>$status]);
    }
    public function complete($language,array $items,$timeout=null,$runDeadline=null) {
        $requestBudget=$timeout ?? $this->config['timeout_seconds'];
        $deadline=translationClock()+$requestBudget;
        $runLimited=$runDeadline!==null && $runDeadline<=$deadline;
        if($runDeadline!==null)$deadline=min($deadline,$runDeadline);
        $minimum=$runDeadline!==null?minimumInferenceSeconds($this->config):0;
        $remainingBudget=function()use($deadline,$runDeadline,$runLimited,$minimum,$requestBudget){
            $remaining=$deadline-translationClock();
            if($remaining<=0 || $remaining<$minimum)throw new ApiError('time_budget',true,0,[
                'failure_type'=>'budget','budget_scope'=>$runLimited?'run':'request',
                'configured_timeout_seconds'=>$this->config['timeout_seconds'],'request_budget_seconds'=>$requestBudget,
                'run_remaining_seconds'=>$runDeadline!==null?max(0,$runDeadline-translationClock()):null,
                'minimum_request_seconds'=>$minimum
            ]);
            return $remaining;
        };
        $renewed=false;
        while(true){
            $remaining=$remainingBudget();
            try{$token=$this->token();}
            catch(ApiError $e){
                if($this->config['auth_mode']!=='dedicated' || $renewed ||
                    !in_array($e->getMessage(),['missing_dedicated_access_token','dedicated_token_expired'],true))throw $e;
                $renewed=true;$this->renewDedicatedToken($deadline);continue;
            }
            if(requestTextTokens($language,$items,$this->config)>inputContextBudget($this->config))
                throw new ApiError('context_token_budget_exceeded');
            $payload=['access_token'=>$token,'endpoint'=>$this->config['api_endpoint'],'params'=>[
                'messages'=>[
                    ['role'=>'system','content'=>[['type'=>'text','text'=>systemPrompt($this->config['glossary'] ?? [])]]],
                    ['role'=>'user','content'=>[['type'=>'text','text'=>json_encode(['target_language'=>$language,'items'=>$items],JSON_UNESCAPED_UNICODE)]]]
                ],'tools'=>[],'tool_choice'=>'none','temperature'=>0,'max_tokens'=>$this->config['output_tokens']
            ]];
            if($this->config['structured_output'])$payload['params']['response_format']=completionResponseFormat($items);
            $body=json_encode($payload,JSON_UNESCAPED_UNICODE);
            $remaining=$remainingBudget();
            try{
                $reply=call_user_func($this->transport,$this->config['api_url'],[
                    'Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$token
                ],$body,$remaining);
            }catch(ApiError $e){
                $e->diagnostics+=['configured_timeout_seconds'=>$this->config['timeout_seconds'],
                    'request_budget_seconds'=>$requestBudget,'budget_scope'=>$runLimited?'run':'request',
                    'run_remaining_seconds'=>$runDeadline!==null?max(0,$runDeadline-translationClock()):null];
                if(($e->diagnostics['curl_errno'] ?? null)===28 && $runLimited && translationClock()>=$runDeadline)
                    throw new ApiError('time_budget',true,$e->retryAfter,$e->diagnostics);
                throw $e;
            }
            if($reply['status']===401 && $this->config['auth_mode']==='dedicated' && !$renewed){
                $renewed=true;$this->renewDedicatedToken($deadline);continue;
            }
            $this->checkHttp($reply,'api');
            $diagnostics=($reply['diagnostics'] ?? [])+['http_status'=>$reply['status'],'response_bytes'=>strlen($reply['body'])];
            if(strlen($reply['body'])>responseByteLimit($this->config))throw new ApiError('response_size_exceeded',true,0,$diagnostics);
            if(!preg_match('//u',$reply['body']))throw new ApiError('invalid_gateway_response',true,0,$diagnostics+['json_error'=>JSON_ERROR_UTF8,'failure_type'=>'encoding']);
            $json=json_decode($reply['body'],true);
            if(!is_array($json) || isset($json['error']) || !isset($json['choices'])) throw new ApiError('invalid_gateway_response',true,0,
                $diagnostics+['json_error'=>json_last_error(),'failure_type'=>json_last_error()===JSON_ERROR_NONE?'gateway_schema':'json']);
            return $json;
        }
    }
}
