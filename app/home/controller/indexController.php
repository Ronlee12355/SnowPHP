<?php
namespace app\home\controller;

use app\home\model\mySiteModel;

class indexController extends \core\snow{
    public function index(){
        $model=new mySiteModel();
        $essayList=$model->getEssays(20);

        $this->assign('title','文章列表');
        $this->assign('essayList',$essayList);
        $this->render();
    }
}
