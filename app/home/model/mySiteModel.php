<?php

namespace app\home\model;

class mySiteModel extends \core\lib\model{
    public $table='ms_essay';

    public function getEssays(int $limit=20){
        if($limit <= 0 || $limit > 100){
            $limit=20;
        }
        return $this->select($this->table,'*',[
            'LIMIT'=>$limit
        ]);
    }
}
