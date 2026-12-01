<?php
namespace component;

class Upload{
    public $allow_file_type=[];
    protected $file_name;
    public $file_size=8888888;
    public $ext;
    public $allow_mime=[];
    public $destination;
    public $upload_file_name;
    protected $error='';
    protected $final_desc;

    public function __construct($fileName='file'){
        if(!isset($_FILES[$fileName]) || !is_array($_FILES[$fileName])){
            throw new \Exception('No such file in the post');
        }
        foreach(['name','tmp_name','size','error'] as $key){
            if(isset($_FILES[$fileName][$key]) && is_array($_FILES[$fileName][$key])){
                throw new \Exception('Multiple file upload is not supported');
            }
        }
        $this->file_name=$_FILES[$fileName];
    }

    public function uploadFile(){
        if(!$this->checkError() || !$this->checkExt() || !$this->checkFileSize() || !$this->checkHttpUpload() || !$this->checkMime() || !$this->checkVaildDest()){
            $this->showError();
        }

        if(!move_uploaded_file($this->file_name['tmp_name'],$this->final_desc)){
            $this->error='Uploading file failed';
            $this->showError();
        }
        return $this->final_desc;
    }

    private function checkError(){
        $error=isset($this->file_name['error']) ? intval($this->file_name['error']) : UPLOAD_ERR_NO_FILE;
        if($error === UPLOAD_ERR_OK){
            return true;
        }

        switch($error){
            case UPLOAD_ERR_INI_SIZE:
                $this->error='超过了PHP配置文件中upload_max_filesize选项的值';
                break;
            case UPLOAD_ERR_FORM_SIZE:
                $this->error='超过了表单中MAX_FILE_SIZE设置的值';
                break;
            case UPLOAD_ERR_PARTIAL:
                $this->error='文件只有部分被上传';
                break;
            case UPLOAD_ERR_NO_FILE:
                $this->error='没有选择上传文件';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $this->error='没有找到临时目录';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $this->error='文件写入失败';
                break;
            case UPLOAD_ERR_EXTENSION:
                $this->error='由于PHP的扩展程序中断文件上传';
                break;
            default:
                $this->error='Uploading file failed';
                break;
        }
        return false;
    }

    private function checkExt(){
        if(!is_array($this->allow_file_type) || count($this->allow_file_type) == 0){
            $this->error='File extension must be an array and contains one elements';
            return false;
        }

        $extension=strtolower(pathinfo((string)$this->file_name['name'],PATHINFO_EXTENSION));
        if($extension === '' || !in_array($extension,$this->allow_file_type,true)){
            $this->error='Not allowed file extension';
            return false;
        }
        $this->ext=$extension;
        return true;
    }

    private function checkFileSize(){
        $size=isset($this->file_name['size']) ? intval($this->file_name['size']) : 0;
        if($size <= 0 || $size > intval($this->file_size)){
            $this->error='File size is bigger than allowed';
            return false;
        }
        return true;
    }

    private function checkHttpUpload(){
        if(!isset($this->file_name['tmp_name']) || !is_uploaded_file($this->file_name['tmp_name'])){
            $this->error='File is not uploaded through http';
            return false;
        }
        return true;
    }

    private function checkMime(){
        if(!is_array($this->allow_mime) || count($this->allow_mime) == 0){
            $this->error='Mime must be an array and contains at least one element';
            return false;
        }

        $mime=$this->detectMime();
        if($mime === ''){
            $this->error='Cannot detect the mime type of the file';
            return false;
        }
        if(!in_array($mime,$this->allow_mime,true)){
            $this->error='Not allowed file type';
            return false;
        }
        return true;
    }

    private function detectMime(){
        $tmpName=$this->file_name['tmp_name'];

        if(class_exists('finfo')){
            $finfo=new \finfo(FILEINFO_MIME_TYPE);
            $mime=$finfo->file($tmpName);
            if(is_string($mime) && $mime !== ''){
                return strtolower($mime);
            }
        }
        if(function_exists('mime_content_type')){
            $mime=mime_content_type($tmpName);
            if(is_string($mime) && $mime !== ''){
                return strtolower($mime);
            }
        }
        return '';
    }

    private function checkVaildDest(){
        if($this->destination == '' || $this->upload_file_name == ''){
            $this->error='Please specific your destinate and upload file name';
            return false;
        }

        $destination=str_replace('\\','/',(string)$this->destination);
        if(strstr($destination,'..')){
            $this->error='Invalid destination';
            return false;
        }
        if(!is_dir($destination)){
            if(!mkdir($destination,0750,true) && !is_dir($destination)){
                $this->error='Cannot create the destination directory';
                return false;
            }
        }

        $uploadName=str_replace('\\','/',(string)$this->upload_file_name);
        if(strstr($uploadName,'/') || strstr($uploadName,'..')){
            $this->error='Invalid upload file name';
            return false;
        }

        if(strtolower(pathinfo($uploadName,PATHINFO_EXTENSION)) !== $this->ext){
            $this->error='Upload file name should end with .'.$this->ext;
            return false;
        }

        $this->final_desc=$destination.'/'.$uploadName;
        if(file_exists($this->final_desc)){
            $this->error='File already exists';
            return false;
        }
        return true;
    }

    private function showError(){
        throw new \Exception($this->error,400);
    }
}
