<?php
namespace OtpLoginPro\WhmcsOtp\Application;

use OtpLoginPro\WhmcsOtp\Support\ModuleLogger;
use OtpLoginPro\WhmcsOtp\Support\Product;
use WHMCS\Database\Capsule;

/**
 * Sends administrator support requests only to the Arsam Net support mailbox.
 *
 * Transport is explicitly selected between WHMCS SMTP (which must be the
 * configured WHMCS provider) and WHMCS's PhpMail provider.
 */
class SupportMailer
{
    const SUPPORT_EMAIL = Product::SUPPORT_EMAIL;
    const MAX_ATTACHMENTS = 5;
    const MAX_ATTACHMENT_BYTES = 5242880;
    const MAX_TOTAL_ATTACHMENT_BYTES = 15728640;

    /** @var array<int,string> */
    private $allowedExtensions = array('jpg','jpeg','png','gif','webp','pdf','txt','log','json','csv','zip');
    /** @var array<int,string> */
    private $blockedExtensions = array('php','php3','php4','php5','php7','php8','phtml','phar','cgi','pl','py','sh','bash','env','ini','conf','pem','key','crt','cer','p12','pfx');

    /** @return array<string,string> */
    public function administratorInfo()
    {
        $adminId = isset($_SESSION['adminid']) ? (int) $_SESSION['adminid'] : 0;
        if ($adminId <= 0) { return array('id'=>'0','name'=>'','email'=>''); }
        try {
            $row = Capsule::table('tbladmins')->select('id','firstname','lastname','username','email')->where('id',$adminId)->first();
            if (!$row) { return array('id'=>(string)$adminId,'name'=>'','email'=>''); }
            $name = trim((string)$row->firstname.' '.(string)$row->lastname);
            if ($name === '') { $name = (string)$row->username; }
            return array('id'=>(string)$row->id,'name'=>$name,'email'=>isset($row->email)?trim((string)$row->email):'');
        } catch (\Exception $e) { return array('id'=>(string)$adminId,'name'=>'','email'=>''); }
    }

    /** @param string $transport @return string */
    public function providerName($transport = 'smtp')
    {
        if ((string)$transport === 'phpmail') { return 'PhpMail'; }
        $config = $this->mailConfig();
        $module = isset($config['module']) ? trim((string) $config['module']) : '';
        $normalized = strtolower(preg_replace('/[^a-z]/i', '', $module));
        // WHMCS 8/9 stores the built-in SMTP provider as `SmtpMail`.
        // Keep `smtp` as a legacy-compatible alias for older installations.
        if (!in_array($normalized, array('smtpmail','smtp'), true)) {
            throw new \RuntimeException('SUPPORT_SMTP_NOT_CONFIGURED');
        }
        return $module !== '' ? $module : 'SmtpMail';
    }

    /** @return string */
    public function generateReference()
    {
        try { $suffix = strtoupper(bin2hex(random_bytes(3))); }
        catch (\Exception $e) { $suffix = strtoupper(substr(md5(uniqid((string)mt_rand(),true)),0,6)); }
        catch (\Throwable $e) { $suffix = strtoupper(substr(md5(uniqid((string)mt_rand(),true)),0,6)); }
        return 'OTP-'.date('ymd').'-'.$suffix;
    }

    /** @param array<string,mixed>|null $upload @return array<int,array<string,mixed>> */
    public function prepareAttachments($upload)
    {
        if (!is_array($upload) || !isset($upload['name'])) { return array(); }
        $names = is_array($upload['name']) ? $upload['name'] : array($upload['name']);
        $tmpNames = is_array($upload['tmp_name']) ? $upload['tmp_name'] : array($upload['tmp_name']);
        $sizes = is_array($upload['size']) ? $upload['size'] : array($upload['size']);
        $errors = is_array($upload['error']) ? $upload['error'] : array($upload['error']);
        $files=array(); $total=0;
        foreach ($names as $index=>$originalName) {
            $originalName=trim((string)$originalName);
            $error=isset($errors[$index])?(int)$errors[$index]:UPLOAD_ERR_NO_FILE;
            if ($originalName==='' || $error===UPLOAD_ERR_NO_FILE) { continue; }
            if ($error!==UPLOAD_ERR_OK) { throw new \RuntimeException('SUPPORT_ATTACHMENT_UPLOAD_ERROR'); }
            if (count($files)>=self::MAX_ATTACHMENTS) { throw new \RuntimeException('SUPPORT_ATTACHMENT_COUNT'); }
            $safeName=basename(str_replace('\\','/',$originalName));
            $lowerName=strtolower($safeName);
            $extension=strtolower((string)pathinfo($safeName,PATHINFO_EXTENSION));
            $tmp=isset($tmpNames[$index])?(string)$tmpNames[$index]:'';
            $size=isset($sizes[$index])?(int)$sizes[$index]:0;
            if ($safeName==='' || strpos($safeName,"\0")!==false || $tmp==='' || !is_uploaded_file($tmp)) { throw new \RuntimeException('SUPPORT_ATTACHMENT_INVALID'); }
            if ($size<=0 || $size>self::MAX_ATTACHMENT_BYTES) { throw new \RuntimeException('SUPPORT_ATTACHMENT_SIZE'); }
            $total+=$size;
            if ($total>self::MAX_TOTAL_ATTACHMENT_BYTES) { throw new \RuntimeException('SUPPORT_ATTACHMENT_TOTAL_SIZE'); }
            if ($extension==='' || in_array($extension,$this->blockedExtensions,true) || !in_array($extension,$this->allowedExtensions,true)) { throw new \RuntimeException('SUPPORT_ATTACHMENT_TYPE'); }
            if ($lowerName==='.env' || $lowerName==='configuration.php' || preg_match('/\.(?:pem|key|p12|pfx|crt|cer)$/i',$lowerName)) { throw new \RuntimeException('SUPPORT_ATTACHMENT_SENSITIVE'); }
            $files[]=array('name'=>$safeName,'tmp_name'=>$tmp,'size'=>$size,'extension'=>$extension);
        }
        return $files;
    }

    /**
     * @param string $subject
     * @param string $body
     * @param array<string,string> $context
     * @param array<int,array<string,mixed>> $attachments
     * @param string $reference
     * @param string $transport smtp|phpmail
     * @return array<string,mixed>
     */
    public function send($subject,$body,array $context=array(),array $attachments=array(),$reference='',$transport='smtp')
    {
        $subject=trim((string)$subject); $body=trim((string)$body); $reference=trim((string)$reference);
        $transport=in_array((string)$transport,array('smtp','phpmail'),true)?(string)$transport:'smtp';
        if ($subject==='' || $body==='') { throw new \InvalidArgumentException('Support subject and message are required.'); }
        if ($reference==='') { $reference=$this->generateReference(); }
        if (!class_exists('\\WHMCS\\Mail\\Message') || !class_exists('\\WHMCS\\Module\\Mail')) { throw new \RuntimeException('WHMCS mail provider classes are not available.'); }

        $config=$this->mailConfig();
        $provider=$transport==='phpmail'?'PhpMail':$this->providerName('smtp');
        $params=$transport==='phpmail'?array():(isset($config['configuration'])&&is_array($config['configuration'])?$config['configuration']:array());
        $systemSender=$this->systemSender();
        $admin=$this->administratorInfo();

        $message=new \WHMCS\Mail\Message();
        $message->addRecipient('to',self::SUPPORT_EMAIL,'Arsam Net Support');
        if ($systemSender['name']!=='') { $message->setFromName($systemSender['name']); }
        if ($systemSender['email']!=='' && filter_var($systemSender['email'],FILTER_VALIDATE_EMAIL)) { $message->setFromEmail($systemSender['email']); }
        // Use the authenticated WHMCS system sender for deliverability. The administrator
        // becomes Reply-To so replies still return to the person who submitted the request.
        if (!empty($admin['email']) && filter_var($admin['email'],FILTER_VALIDATE_EMAIL) && method_exists($message,'setReplyTo')) {
            $message->setReplyTo($admin['email'], isset($admin['name']) ? (string)$admin['name'] : '');
        }
        $message->setSubject('['.$reference.'] '.substr($subject,0,160));
        $bodies=$this->buildBodies($body,$context,$reference,$attachments);
        // Intentionally bypass WHMCS email templates/global header-footer wrappers.
        $message->setBody($bodies['html']);
        $message->setPlainText($bodies['plain']);
        if (method_exists($message,'setHeader')) { $message->setHeader('X-ArsamNet-Support-Reference',$reference); }

        $attachmentNames=array();
        foreach ($attachments as $attachment) {
            $name=isset($attachment['name'])?(string)$attachment['name']:'';
            $path=isset($attachment['tmp_name'])?(string)$attachment['tmp_name']:'';
            if ($name!==''&&$path!=='') { $message->addFileAttachment($name,$path); $attachmentNames[]=$name; }
        }

        ModuleLogger::event('admin.support.send_start',array(
            'provider'=>$provider,'transport'=>$transport,'admin_id'=>$admin['id'],
            'support_email'=>self::SUPPORT_EMAIL,'reference'=>$reference,'attachment_count'=>count($attachmentNames),
        ),array('result'=>'prepared'));
        try {
            $mailModule=$this->mailModule($provider);
            $result=$this->sendMessage($mailModule,$message,$params);
            ModuleLogger::event('admin.support.request',array(
                'provider'=>$provider,'transport'=>$transport,'admin_id'=>$admin['id'],'support_email'=>self::SUPPORT_EMAIL,
                'reference'=>$reference,'attachments'=>$attachmentNames,
            ),array('result'=>'success','provider_result'=>is_scalar($result)?(string)$result:gettype($result)));
            return array('reference'=>$reference,'provider'=>$provider,'transport'=>$transport,'attachment_names'=>$attachmentNames,'result'=>$result);
        } catch (\Exception $e) {
            ModuleLogger::event('admin.support.request',array('provider'=>$provider,'transport'=>$transport,'admin_id'=>$admin['id'],'support_email'=>self::SUPPORT_EMAIL,'reference'=>$reference,'attachments'=>$attachmentNames),array('result'=>'failure','exception_class'=>get_class($e),'message'=>$e->getMessage()));
            throw $e;
        } catch (\Throwable $e) {
            ModuleLogger::event('admin.support.request',array('provider'=>$provider,'transport'=>$transport,'admin_id'=>$admin['id'],'support_email'=>self::SUPPORT_EMAIL,'reference'=>$reference,'attachments'=>$attachmentNames),array('result'=>'failure','exception_class'=>get_class($e),'message'=>$e->getMessage()));
            throw $e;
        }
    }

    /** @param string $provider @return object */
    private function mailModule($provider)
    {
        $factory=new \ReflectionMethod('\\WHMCS\\Module\\Mail','factory');
        if ($factory->getNumberOfParameters()>0) { return \WHMCS\Module\Mail::factory($provider); }
        return \WHMCS\Module\Mail::factory();
    }

    /** @param object $mailModule @param \WHMCS\Mail\Message $message @param array<string,mixed> $params @return mixed */
    private function sendMessage($mailModule,$message,array $params)
    {
        if (!is_object($mailModule)||!method_exists($mailModule,'send')) { throw new \RuntimeException('The configured WHMCS Mail Provider could not be loaded.'); }
        $method=new \ReflectionMethod($mailModule,'send'); $parameters=$method->getParameters();
        if (!$parameters) { throw new \RuntimeException('The configured WHMCS Mail Provider exposes an invalid send method.'); }
        $first=$parameters[0]; $typeName=''; $type=$first->getType();
        if ($type&&method_exists($type,'getName')) { $typeName=ltrim((string)$type->getName(),'\\'); }
        if ($first->getName()==='message'||$typeName==='WHMCS\\Mail\\Message') { return $mailModule->send($message); }
        if (count($parameters)>=2) { return $mailModule->send($params,$message); }
        return $mailModule->send($message);
    }

    /** @return array<string,mixed> */
    private function mailConfig()
    {
        $value=(string)Capsule::table('tblconfiguration')->where('setting','MailConfig')->value('value');
        if ($value==='') { return array('module'=>'PhpMail','configuration'=>array()); }
        $plain=$value;
        if (function_exists('decrypt')) {
            try { $candidate=decrypt($value); if (is_string($candidate)&&trim($candidate)!=='') { $plain=$candidate; } }
            catch (\Exception $e) { $plain=$value; } catch (\Throwable $e) { $plain=$value; }
        }
        $decoded=json_decode($plain,true);
        if (!is_array($decoded)) { throw new \RuntimeException('The WHMCS Mail Provider configuration could not be read.'); }
        if (!isset($decoded['configuration'])||!is_array($decoded['configuration'])) { $decoded['configuration']=array(); }
        return $decoded;
    }

    /** @return array<string,string> */
    private function systemSender()
    {
        $name=''; $email='';
        try {
            $rows=Capsule::table('tblconfiguration')->whereIn('setting',array('CompanyName','SystemEmailsFromName','SystemEmailsFromEmail'))->pluck('value','setting');
            if (is_object($rows)&&method_exists($rows,'toArray')) { $rows=$rows->toArray(); }
            if (is_array($rows)) {
                $name=isset($rows['SystemEmailsFromName'])?(string)$rows['SystemEmailsFromName']:(isset($rows['CompanyName'])?(string)$rows['CompanyName']:'');
                $email=isset($rows['SystemEmailsFromEmail'])?(string)$rows['SystemEmailsFromEmail']:'';
            }
        } catch (\Exception $e) {} catch (\Throwable $e) {}
        return array('name'=>$name!==''?$name:'WHMCS','email'=>$email);
    }

    /** @param string $body @param array<string,string> $context @param string $reference @param array<int,array<string,mixed>> $attachments @return array<string,string> */
    private function buildBodies($body,array $context,$reference,array $attachments)
    {
        $e=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
        $context=array_merge(array('Request Reference'=>(string)$reference),$context);

        $html='<div style="font-family:Arial,Tahoma,sans-serif;line-height:1.75;color:#1f2937">'
            .'<p style="white-space:pre-wrap">'.nl2br($e($body)).'</p>'
            .'<hr><h3 style="margin-bottom:10px">Technical Information</h3><table cellpadding="5" cellspacing="0" border="0">';
        $plain=(string)$body."\n\nTechnical Information\n---------------------\n";
        foreach ($context as $label=>$value) {
            $html.='<tr><td valign="top"><strong>'.$e($label).'</strong></td><td><pre style="margin:0;white-space:pre-wrap;font-family:inherit">'.$e($value).'</pre></td></tr>';
            $plain.=(string)$label.': '.(string)$value."\n";
        }
        $html.='</table>';
        if ($attachments) {
            $html.='<hr><h3 style="margin-bottom:10px">Attachments</h3><ul>';
            $plain.="\nAttachments\n-----------\n";
            foreach ($attachments as $attachment) {
                $name=(string)(isset($attachment['name'])?$attachment['name']:'');
                $html.='<li>'.$e($name).'</li>';
                $plain.='- '.$name."\n";
            }
            $html.='</ul>';
        }
        return array('html'=>$html.'</div>','plain'=>trim($plain));
    }

}
