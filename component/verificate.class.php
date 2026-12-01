<?php
namespace component;

class Verify{
    private $_width;
    private $_height;
    private $_num_of_code;
    private $_file_type;
    private $_image;
    public $font=5;
    private $_code='abcdefghijklmnopqrstuvwxyz123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function __construct($width=120,$height=40,$code_num=4,$file_type='png'){
        if(session_status() == PHP_SESSION_DISABLED){
            throw new \Exception('Session is disabled');
        }
        if(session_status() == PHP_SESSION_NONE){
            session_start();
        }

        $width=intval($width);
        $height=intval($height);
        if($width < 40 || $width > 500 || $height < 20 || $height > 200){
            throw new \Exception('Invalid captcha size');
        }
        if(!in_array($file_type,['png','jpeg','gif'],true)){
            throw new \Exception('Invalid captcha file type');
        }

        $this->_width=$width;
        $this->_height=$height;
        $this->_num_of_code=($code_num >= 3 && $code_num <= 6) ? intval($code_num) : 4;
        $this->_file_type=$file_type;
        $_SESSION['verify_code']='';

        if(!function_exists('imagecreatetruecolor')){
            throw new \Exception('GD extension is required');
        }
        $this->_image=imagecreatetruecolor($this->_width,$this->_height);
        imagefill($this->_image,0,0,imagecolorallocate($this->_image,255,255,255));
    }

    public function getCode(){
        $final_code='';
        for($i=0;$i < $this->_num_of_code;$i++){
            $num=substr($this->_code,rand(0,strlen($this->_code)-1),1);
            $final_code.=$num;

            $color=imagecolorallocate($this->_image,rand(0,120),rand(0,120),rand(0,120));
            $x=intval(($i*$this->_width)/$this->_num_of_code)+rand(3,8);
            $y=rand(2,max(2,intval(($this->_height-$this->getFontHeight())/2)));
            imagestring($this->_image,$this->getFont(),$x,$y,$num,$color);
        }

        $this->makePoint();
        $this->makeLine();
        $_SESSION['verify_code']=$final_code;
        return $final_code;
    }

    public function output(){
        ob_start();
        if($this->_file_type === 'jpeg'){
            imagejpeg($this->_image);
            $contentType='image/jpeg';
        }elseif($this->_file_type === 'gif'){
            imagegif($this->_image);
            $contentType='image/gif';
        }else{
            imagepng($this->_image);
            $contentType='image/png';
        }
        $content=ob_get_clean();

        header('Content-Type: '.$contentType);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        echo $content;
    }

    static public function check($code){
        if(session_status() == PHP_SESSION_DISABLED){
            return false;
        }
        if(session_status() == PHP_SESSION_NONE){
            session_start();
        }

        $code=strtolower(trim((string)$code));
        $sessionCode=isset($_SESSION['verify_code']) ? strtolower((string)$_SESSION['verify_code']) : '';
        if($sessionCode === ''){
            return false;
        }

        $_SESSION['verify_code']='';
        if($code === ''){
            return false;
        }
        return $code === $sessionCode;
    }

    private function getFont(){
        $font=intval($this->font);
        if($font < 1 || $font > 5){
            $font=5;
        }
        return $font;
    }

    private function getFontHeight(){
        return imagefontheight($this->getFont());
    }

    private function makePoint(){
        for($i=0;$i < 100;$i++){
            $color=imagecolorallocate($this->_image,rand(50,200),rand(50,200),rand(50,200));
            imagesetpixel($this->_image,rand(0,$this->_width-1),rand(0,$this->_height-1),$color);
        }
    }

    private function makeLine(){
        for($i=0;$i < 4;$i++){
            $color=imagecolorallocate($this->_image,rand(120,230),rand(120,230),rand(120,230));
            imageline($this->_image,0,rand(0,$this->_height-1),$this->_width-1,rand(0,$this->_height-1),$color);
        }
    }

    public function __destruct(){
        if($this->_image){
            imagedestroy($this->_image);
        }
    }
}
