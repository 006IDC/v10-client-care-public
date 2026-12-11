<?php
namespace addon\six_client_care\controller;
use app\event\controller\PluginAdminBaseController;
use addon\six_client_care\service\Catalog;
use addon\six_client_care\service\Rules;
use addon\six_client_care\service\Engine;
use addon\six_client_care\service\Authorization;
use think\facade\Db;
class AdminController extends PluginAdminBaseController
{
    protected function actionResult(callable $fn)
    {
        try {
            $admin=get_admin_id();
            if(!$admin || !Catalog::enabled()) return json(['status'=>403,'msg'=>'请登录并启用用户关怀插件'],403);
            $data=$fn();return json(['status'=>200,'msg'=>'操作成功','data'=>$data]);
        } catch(\InvalidArgumentException $e) { return json(['status'=>400,'msg'=>$e->getMessage()]); }
        catch(\Throwable $e) { return json(['status'=>500,'msg'=>'操作未完成，请稍后重试或联系管理员'],500); }
    }
    protected function params(): array { return $this->request->param(); }
    protected function pagination(): array { $p=$this->params();return [max(1,(int)($p['page']??1)),max(1,min(100,(int)($p['limit']??20)))]; }
    public function metadata(){return $this->actionResult(function(){
        $data=Catalog::metadata();
        $admin=(int)get_admin_id();
        $base='addon\\six_client_care\\controller\\AdminController::';
        $rules=$admin===1 ? null : (new \app\admin\model\AuthRuleModel())->getAdminAuthRule($admin);
        $data['permissions']=[];
        foreach(['view'=>'metadata','manage'=>'create','records'=>'runs','retry'=>'retry'] as $key=>$method) {
            $data['permissions'][$key]=$admin===1 || in_array($base.$method,$rules,true);
        }
        return $data;
    });}
    public function mode(){return $this->actionResult(function(){
        $enabled=$this->request->param('live_delivery');
        if(!in_array($enabled,[true,false,0,1,'0','1'],true)) throw new \InvalidArgumentException('投递模式无效');
        return ['live_delivery'=>Catalog::setLiveDelivery(in_array($enabled,[true,1,'1'],true))];
    });}
    public function clients(){return $this->actionResult(function(){
        $term=trim((string)$this->request->param('keywords',''));$ids=$this->request->param('ids',[]);
        if(!is_array($ids)||count($ids)>1000) throw new \InvalidArgumentException('客户选择格式无效');
        $ids=array_values(array_filter(array_map('intval',$ids),function($id){return $id>0;}));
        return \addon\six_client_care\service\NativeClientSelector::listing($term,$ids);
    });}
    public function rules(){return $this->actionResult(function(){
        $p=$this->params();[$page,$limit]=$this->pagination();$q=Db::name('addon_six_client_care_rule')->where('deleted_at',0);
        if(!empty($p['keywords'])) $q->whereLike('title','%'.mb_substr($p['keywords'],0,120).'%');
        foreach(['status','channel'] as $key) if(!empty($p[$key])) $q->where($key,$p[$key]);
        $count=(clone $q)->count();$rows=$q->order('id','desc')->page($page,$limit)->select()->toArray();
        foreach($rows as &$r){$r=Rules::decode($r);$r['last_run']=Db::name('addon_six_client_care_run')->where('rule_id',$r['id'])->order('id','desc')->field('id,status,scheduled_at,reason')->find();}unset($r);
        return ['list'=>$rows,'count'=>$count];
    });}
    public function detail(){return $this->actionResult(function(){return Rules::get((int)$this->request->param('id'));});}
    public function create(){return $this->actionResult(function(){return Rules::save($this->params());});}
    public function update(){return $this->actionResult(function(){return Rules::save($this->params(),(int)$this->request->param('id'));});}
    public function status(){return $this->actionResult(function(){return Rules::change((int)$this->request->param('id'),(int)$this->request->param('version'),(string)$this->request->param('status'));});}
    public function delete(){return $this->actionResult(function(){return Rules::change((int)$this->request->param('id'),(int)$this->request->param('version'),'deleted');});}
    public function preview(){return $this->actionResult(function(){return Rules::preview($this->params());});}
    public function synthetic(){return $this->actionResult(function(){return Rules::syntheticPreview($this->params());});}
    public function runs(){return $this->actionResult(function(){
        [$page,$limit]=$this->pagination();$q=Db::name('addon_six_client_care_run');$id=(int)$this->request->param('rule_id');if($id)$q->where('rule_id',$id);
        $count=(clone $q)->count();$list=$q->field('id,rule_id,scheduled_at,status,created_at,finished_at,reason')->order('id','desc')->page($page,$limit)->select()->toArray();
        foreach($list as &$r){$r['counts']=Db::name('addon_six_client_care_delivery')->where('run_id',$r['id'])->group('status')->column('count(*)','status');}unset($r);
        return ['list'=>$list,'count'=>$count];
    });}
    public function deliveries(){return $this->actionResult(function(){
        [$page,$limit]=$this->pagination();$runId=(int)$this->request->param('run_id');
        $run=Db::name('addon_six_client_care_run')->where('id',$runId)->find();
        if(!$run) throw new \InvalidArgumentException('发送批次不存在');
        $q=Db::name('addon_six_client_care_delivery')->alias('delivery')->where('delivery.run_id',$runId);
        $count=(clone $q)->count();
        $rows=$q->leftJoin('addon_six_client_care_message message','message.delivery_id=delivery.id')
            ->field('delivery.id,delivery.run_id,delivery.client_id,delivery.host_id,delivery.username,delivery.contact,delivery.status,delivery.reason,delivery.attempt,delivery.created_at,delivery.finished_at,message.read_at')
            ->order('delivery.id')->page($page,$limit)->select()->toArray();
        return ['list'=>$rows,'count'=>$count];
    });}
    public function retry(){return $this->actionResult(function(){return (new Engine())->retry((int)$this->request->param('id'));});}
}
