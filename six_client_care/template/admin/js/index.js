(function () {
  'use strict';
  const copy = value => JSON.parse(JSON.stringify(value));
  function api(method, path, data) {
    const config = {method, url: '/six_client_care' + path};
    config[method === 'get' ? 'params' : 'data'] = data || {};
    return Axios(config).then(response => {
      const result = response.data;
      if (!result || Number(result.status) !== 200) throw new Error((result && result.msg) || '请求未完成');
      return result.data;
    }).catch(error => {
      const result = error.response ? error.response.data : error.data;
      throw new Error((result && result.msg) || error.message || '网络请求失败，请重试');
    });
  }
  function defaults(timezone) {
    const next = new Date(Date.now() + 5 * 60000);
    const parts = new Intl.DateTimeFormat('sv-SE', {timeZone: timezone, year:'numeric', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit', hourCycle:'h23'}).formatToParts(next);
    const p = {}; parts.forEach(x => {p[x.type] = x.value;});
    return {title:'',channel:'inbox',interface_name:'',body:'',granularity:'client',
      filters:{client_ids:[],registered_from:'',registered_until:'',inactive_days:0,has_host:false,product_ids:[],group_ids:[],module_names:[],host_statuses:['Active']},
      schedule:{kind:'once',start_date:p.year+'-'+p.month+'-'+p.day,end_date:'',time:p.hour+':'+p.minute,timezone,weekdays:[1],month_day:1,interval_days:1,dispatch_window_minutes:60}};
  }
  let mounted = false;
  function mount() {
    const root = document.getElementById('six-care-app');
    if (mounted || !root || !document.getElementById('content')) return;
    mounted = true;
    if (typeof Vue === 'undefined' || typeof Axios === 'undefined') {
      document.getElementById('six-care-app').removeAttribute('v-cloak');
      document.getElementById('six-care-app').textContent = '页面依赖加载失败，请刷新页面。';
      return;
    }
    new Vue({
      el:'#content',
      data() {return {
        view:'rules',error:'',notice:'',busy:false,loading:false,
        allowed:{view:false,manage:false,records:false,retry:false},
        channels:{inbox:'站内信',email:'邮件'},ruleStates:['draft','enabled','paused','ended','error'],
        kindLabels:{once:'仅一次',daily:'每天',weekly:'每周',monthly:'每月',interval:'每隔 N 天'},
        weekdays:[1,2,3,4,5,6,7].map((value,index)=>({value,label:['周一','周二','周三','周四','周五','周六','周日'][index]})),
        hostStates:[{value:'Active',label:'使用中'},{value:'Pending',label:'开通中'},{value:'Suspended',label:'已暂停'},{value:'Grace',label:'宽限期'}],
        query:{keywords:'',status:'',channel:'',page:1,limit:20},rules:[],ruleCount:0,
        meta:{timezone:'UTC',live_delivery:false,interfaces:{email:[]},products:[],groups:[],modules:[],variables:[]},
        form:defaults('UTC'),syntheticResult:null,selectedVariable:'',channelDrafts:{},previousChannel:'inbox',
        clientSearch:'',clientOptions:[],clientTimer:null,clientSequence:0,
        previewData:null,previewLoading:false,previewRule:null,previewPage:1,previewFromEditor:false,previewSequence:0,
        recordRule:{},runs:[],runCount:0,runPage:1,recordsLoading:false,selectedRun:null,deliveries:[],deliveryPage:1,deliveryCount:0
      };},
      computed:{
        interfaces(){return this.meta.interfaces[this.form.channel] || [];},
        availableVariables(){
          const labels={system_website_name:'网站名称',system_website_url:'网站地址',client_username:'客户名称',client_company:'客户公司',client_id:'客户 ID',matched_product_count:'匹配产品数',product_name:'产品名称',product_id:'商品 ID',host_id:'产品实例 ID',product_due_time:'产品到期时间'};
          return this.meta.variables.filter(k=>this.form.granularity==='host'||!['product_name','product_id','host_id','product_due_time'].includes(k)).map(key=>({key,label:labels[key]||key}));
        }
      },
      mounted(){document.title='用户关怀';},
      async created(){
        try {this.meta=await api('get','/metadata');this.allowed=this.meta.permissions;this.form=defaults(this.meta.timezone);await this.loadRules();}
        catch(e){this.error=e.message;}
      },
      beforeDestroy(){clearTimeout(this.clientTimer);},
      methods:{
        async syntheticTest(){
          this.syncBody();this.syntheticResult=null;this.error='';
          try{this.syntheticResult=await api('post','/synthetic',copy(this.form));}
          catch(e){this.error=e.message;}
        },
        async changeMode(){
          if(this.busy)return;
          const enabled=!this.meta.live_delivery;
          if(!confirm(enabled?'启用实际投递？仅以后新建的批次会真正发送，请先用指定客户的模拟规则核对名单与内容。':'改回模拟投递？待发送的实际批次将记录为模拟，不再发送。'))return;
          this.busy=true;this.error='';
          try{const result=await api('put','/mode',{live_delivery:enabled});this.meta.live_delivery=result.live_delivery;this.notice=enabled?'已启用实际投递。':'已切换为模拟投递。';}
          catch(e){this.error=e.message;}
          finally{this.busy=false;}
        },
        async loadRules(){this.loading=true;this.error='';try{const r=await api('get','/rules',this.query);this.rules=r.list;this.ruleCount=Number(r.count);}catch(e){this.error=e.message;this.rules=[];}finally{this.loading=false;}},
        backToRules(){if(this.view==='editor'&&!confirm('离开编辑页？尚未保存的修改将丢失。'))return;this.view='rules';this.error='';this.previewSequence++;this.loadRules();},
        restoreEditor(){this.$nextTick(()=>{if(this.$refs.bodyEditor)this.$refs.bodyEditor.innerHTML=this.form.body;});},
        newRule(){this.form=defaults(this.meta.timezone);this.channelDrafts={};this.previousChannel='inbox';this.error='';this.notice='';this.clientOptions=[];this.clientSearch='';this.view='editor';this.restoreEditor();this.searchClients();},
        async edit(id){this.error='';try{const r=await api('get','/rules/'+id);const base=defaults(this.meta.timezone);this.form=Object.assign(base,r,{filters:Object.assign(base.filters,r.filters),schedule:Object.assign(base.schedule,r.schedule)});this.previousChannel=r.channel;this.channelDrafts={};this.notice=this.needsAuthorization(r)?'此历史规则已暂停。请核对目标客户、内容和时间；保存后由当前管理员负责授权，再启用推送。':'';this.view='editor';this.clientSearch='';this.restoreEditor();this.searchClients();}catch(e){this.error=e.message;}},
        changeChannel(){
          this.channelDrafts[this.previousChannel]={body:this.form.body,interface_name:this.form.interface_name};
          Object.assign(this.form,this.channelDrafts[this.form.channel]||{body:'',interface_name:''});
          this.previousChannel=this.form.channel;this.restoreEditor();
        },
        syncBody(){if(this.$refs.bodyEditor)this.form.body=this.$refs.bodyEditor.innerHTML;},
        richCommand(command){if(!this.$refs.bodyEditor)return;this.$refs.bodyEditor.focus();document.execCommand(command,false,null);this.syncBody();},
        addLink(){const url=prompt('请输入完整链接（https://、http:// 或 mailto:）');if(!url)return;if(!/^(https?:\/\/|mailto:)/i.test(url)){this.error='链接必须以 https://、http:// 或 mailto: 开头';return;}this.$refs.bodyEditor.focus();document.execCommand('createLink',false,url);this.syncBody();},
        insertVariable(){if(!this.selectedVariable||!this.$refs.bodyEditor)return;this.$refs.bodyEditor.focus();document.execCommand('insertText',false,'@var('+this.selectedVariable+')');this.syncBody();},
        pasteText(event){event.preventDefault();document.execCommand('insertText',false,event.clipboardData.getData('text/plain'));this.syncBody();},
        searchClients(){clearTimeout(this.clientTimer);const seq=++this.clientSequence;this.clientTimer=setTimeout(async()=>{try{const r=await api('get','/clients',{keywords:this.clientSearch,ids:this.form.filters.client_ids});if(seq===this.clientSequence)this.clientOptions=r.list;}catch(e){if(seq===this.clientSequence)this.error=e.message;}},250);},
        async save(enable){
          if(this.busy)return;this.syncBody();this.busy=true;this.error='';
          try{
            const data=copy(this.form);data.enable=enable;
            if(enable){const p=await api('post','/preview',data);if(!confirm('将启用此推送。\n预计 '+p.total_clients+' 位客户、'+p.eligible_messages+' 条可发送消息。\n下次执行：'+(p.next_times.length?this.formatTime(p.next_times[0]):'无未来执行时间')+'\n确认保存并启用？'))return;}
            await api(data.id?'put':'post',data.id?'/rules/'+data.id:'/rules',data);
            this.notice=enable?'推送已启用。':'规则已保存，当前未启用。';this.view='rules';await this.loadRules();
          }catch(e){this.error=e.message;}finally{this.busy=false;}
        },
        async toggle(row){
          if(this.busy)return;this.busy=true;this.error='';
          try{if(this.needsAuthorization(row)){await this.edit(row.id);return;}const status=row.status==='enabled'?'paused':'enabled';let message='停用后将取消尚未开始发送的消息。已进入发送中的请求无法撤回。';
            if(status==='enabled'){const p=await api('post','/preview',row);message='预计 '+p.total_clients+' 位客户、'+p.eligible_messages+' 条可发送消息。下次执行：'+(p.next_times.length?this.formatTime(p.next_times[0]):'无未来执行时间');}
            if(!confirm(message+'\n确认'+(status==='enabled'?'启用':'停用')+'？'))return;
            await api('put','/rules/'+row.id+'/status',{version:row.version,status});this.notice=status==='enabled'?'推送已启用。':'推送已停用。';await this.loadRules();
          }catch(e){this.error=e.message;}finally{this.busy=false;}
        },
        async removeRule(row){if(this.busy||!confirm('删除“'+row.title+'”？尚未开始的消息会取消，已有消息和历史记录保留。'))return;this.busy=true;this.error='';try{await api('delete','/rules/'+row.id,{version:row.version});this.notice='推送规则已删除。';await this.loadRules();}catch(e){this.error=e.message;}finally{this.busy=false;}},
        openPreview(row){this.previewRule=copy(row);this.previewPage=1;this.previewFromEditor=false;this.view='preview';this.loadPreview();},
        previewEditor(){this.syncBody();this.previewRule=copy(this.form);this.previewPage=1;this.previewFromEditor=true;this.view='preview';this.loadPreview();},
        async loadPreview(sample){const seq=++this.previewSequence;this.previewLoading=true;this.previewData=null;this.error='';try{const data=Object.assign(copy(this.previewRule),{page:this.previewPage,limit:20},sample||{});const p=await api('post','/preview',data);if(seq===this.previewSequence)this.previewData=p;}catch(e){if(seq===this.previewSequence)this.error=e.message;}finally{if(seq===this.previewSequence)this.previewLoading=false;}},
        sample(c){this.loadPreview({sample_client_id:c.client_id,sample_host_id:c.host_id});},
        returnEditor(){this.previewSequence++;this.view='editor';this.error='';this.restoreEditor();},
        showRuns(row){this.recordRule=row;this.selectedRun=null;this.deliveries=[];this.runPage=1;this.view='records';this.loadRuns();},
        async loadRuns(){this.recordsLoading=true;this.error='';try{const r=await api('get','/runs',{rule_id:this.recordRule.id,page:this.runPage,limit:20});this.runs=r.list;this.runCount=Number(r.count);}catch(e){this.error=e.message;this.runs=[];}finally{this.recordsLoading=false;}},
        async loadDeliveries(){if(!this.selectedRun)return;this.error='';try{const r=await api('get','/deliveries',{run_id:this.selectedRun.id,page:this.deliveryPage,limit:20});this.deliveries=r.list;this.deliveryCount=Number(r.count);}catch(e){this.error=e.message;this.deliveries=[];}},
        async retry(d){if(this.busy||!confirm('重新检查客户资格并重试该条明确未发送的消息？'))return;this.busy=true;this.error='';try{await api('post','/deliveries/'+d.id+'/retry');this.notice='已加入待发送队列。';await this.loadDeliveries();await this.loadRuns();}catch(e){this.error=e.message;}finally{this.busy=false;}},
        formatTime(value){if(!Number(value))return '—';return new Intl.DateTimeFormat('zh-CN',{timeZone:this.meta.timezone,year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).format(new Date(Number(value)*1000));},
        needsAuthorization(row){return !!row.id&&(!row.authorization||!Number(row.authorization.admin_id));},
        stateLabel(s){return ({draft:'草稿',enabled:'已启用',paused:'已停用',ended:'已结束',error:'配置异常',building:'生成名单中',ready:'发送处理中',missed:'超时跳过',cancelled:'已取消',done:'已完成',pending:'待发送',sending:'发送中',inbox:'已写入站内信',simulated:'已模拟',accepted:'接口已受理',failed:'发送前失败',skipped:'已跳过',unknown:'结果未知'})[s]||s;},
        countsText(counts){return Object.keys(counts||{}).map(s=>this.stateLabel(s)+' '+counts[s]).join(' · ')||'暂无消息';},
        audienceSummary(r){const f=r.filters;const text=[];if(f.client_ids.length)text.push(f.client_ids.length+' 位指定客户');if(f.group_ids.length)text.push(f.group_ids.length+' 个商品分组');if(f.product_ids.length)text.push(f.product_ids.length+' 个商品');if(f.module_names.length)text.push(f.module_names.length+' 个模块接口');if(f.inactive_days)text.push('至少 '+f.inactive_days+' 天未登录');if(f.registered_from||f.registered_until)text.push('指定注册日期');if(f.has_host)text.push('必须持有产品');return (text.join('，')||('全部正常客户'))+' · '+(r.granularity==='host'?'按产品发送':'按客户发送');}
      }
    });
  }
  if(document.readyState==='complete')mount();else {const previousOnload=window.onload;window.onload=function(event){mount();if(typeof previousOnload==='function')previousOnload.call(window,event);};}
})();
