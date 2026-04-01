<?php
function h5_asset_url(string $path): string
{
    $file = dirname(__DIR__) . $path;
    $version = is_file($file) ? (string) filemtime($file) : (string) time();
    return $path . '?v=' . $version;
}

function h5_header(string $title): void
{
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . htmlspecialchars($title) . '</title>';
    echo '<link rel="stylesheet" href="' . h5_asset_url('/assets/css/common.css') . '">';
    echo '<script src="' . h5_asset_url('/assets/js/common.js') . '"></script>';
    echo '</head><body><div class="h5-wrap">';
}

function h5_footer(string $active = ''): void
{
    echo '</div>';
    echo '<div class="h5-nav">';
    echo '<a href="/h5/index.php"' . ($active === 'quote' ? ' class="active"' : '') . '>行情</a>';
    echo '<a href="/h5/order_create.php"' . ($active === 'create' ? ' class="active"' : '') . '>去报单</a>';
    echo '<a href="/h5/orders.php"' . ($active === 'orders' ? ' class="active"' : '') . '>我的报单</a>';
    echo '<a href="/h5/profile.php"' . ($active === 'profile' ? ' class="active"' : '') . '>个人中心</a>';
    echo '</div>';
    $fallback = <<<'JS'
if(!window.Api){window.Api={normalizeUrl:function(url){if(typeof url!=="string")return url;if(url.indexOf("/api/index.php/")===0){var r1=url.slice(15).replace(/^\/+/,"");return"/api/index.php?r="+encodeURIComponent(r1)}if(url.indexOf("/api/")===0&&url.indexOf("/api/index.php")!==0){var r2=url.slice(5).replace(/^\/+/,"");return"/api/index.php?r="+encodeURIComponent(r2)}return url},request:function(url,method,data){method=method||"GET";var headers={"X-Requested-With":"XMLHttpRequest"};var body=null;var normalizedUrl=this.normalizeUrl(url);var finalUrl=normalizedUrl;if(method==="GET"&&data&&typeof data==="object"&&!(data instanceof FormData)){var q=new URLSearchParams(data).toString();finalUrl+=(normalizedUrl.indexOf("?")>-1?"&":"?")+q}else if(data instanceof FormData){body=data}else if(data&&method!=="GET"){headers["Content-Type"]="application/json";body=JSON.stringify(data)}return fetch(finalUrl,{method:method,headers:headers,body:body,credentials:"same-origin"}).then(function(r){return r.text().then(function(text){try{return text?JSON.parse(text):{code:r.ok?0:r.status,msg:r.ok?"ok":"请求失败",data:null}}catch(e){return{code:r.ok?500:r.status,msg:"接口返回异常，请检查 Nginx/PHP 配置",data:{status:r.status,body:(text||"").slice(0,300)}}}})}).catch(function(err){return{code:500,msg:"网络请求失败："+(err&&err.message?err.message:"未知错误"),data:null}})},get:function(url,params){return this.request(url,"GET",params)},post:function(url,data){return this.request(url,"POST",data)}}}
if(!window.layer){window.layer={msg:function(message){var toast=document.createElement("div");toast.className="app-toast";toast.textContent=String(message||"");toast.style.cssText="position:fixed;left:50%;top:24px;transform:translateX(-50%);background:rgba(0,0,0,.78);color:#fff;padding:10px 16px;border-radius:999px;z-index:100000;font-size:14px;box-shadow:0 8px 20px rgba(0,0,0,.18);";document.body.appendChild(toast);setTimeout(function(){toast.remove()},2000);return 0},open:function(options){options=options||{};var wrapper=document.createElement("div");var id=Date.now();wrapper.style.cssText="position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:99999;display:flex;align-items:flex-start;justify-content:center;padding:48px 16px;overflow:auto;";var contentIsNode=!!(options.content&&typeof Node!=='undefined'&&options.content instanceof Node);var contentHtml=contentIsNode?\"\":(options.content||\"\");wrapper.innerHTML='<div style=\"width:min('+(Array.isArray(options.area)?options.area[0]:\"640px\")+',92vw);background:#fff;border-radius:14px;box-shadow:0 18px 48px rgba(0,0,0,.2);overflow:hidden;\"><div style=\"padding:14px 18px;font-size:18px;font-weight:700;border-bottom:1px solid #eee;display:flex;justify-content:space-between;align-items:center;\"><span>'+(options.title||\"提示\")+'</span><button type=\"button\" data-close style=\"border:none;background:none;font-size:20px;cursor:pointer;color:#999;\">&times;</button></div><div class=\"layui-layer-content\">'+contentHtml+'</div>'+(Array.isArray(options.btn)&&options.btn.length?'<div style=\"padding:14px 18px;border-top:1px solid #eee;display:flex;gap:10px;justify-content:flex-end;\">'+options.btn.map(function(label,index){return'<button type=\"button\" data-btn=\"'+index+'\" style=\"border:none;border-radius:8px;padding:10px 16px;cursor:pointer;'+(index===0?'background:#b31b1b;color:#fff;':'background:#f1f1f1;color:#333;')+'\">'+label+\"</button>\"}).join(\"\")+\"</div>\":\"\")+\"</div>\";document.body.appendChild(wrapper);if(contentIsNode){try{wrapper.querySelector('.layui-layer-content').appendChild(options.content)}catch(e){}}window.__layerPool=window.__layerPool||{};window.__layerPool[id]=wrapper;wrapper.querySelector(\"[data-close]\").onclick=function(){wrapper.remove();delete window.__layerPool[id]};wrapper.onclick=function(event){if(event.target===wrapper){wrapper.remove();delete window.__layerPool[id]}};wrapper.querySelectorAll(\"[data-btn]\").forEach(function(btn){btn.onclick=function(){var idx=Number(btn.getAttribute(\"data-btn\")||0);if(idx===0&&typeof options.yes===\"function\"){options.yes(id);return}wrapper.remove();delete window.__layerPool[id]}});if(typeof options.success===\"function\"){options.success(wrapper,id)}return id},close:function(index){if(window.__layerPool&&window.__layerPool[index]){window.__layerPool[index].remove();delete window.__layerPool[index]}},confirm:function(message,yes){if(window.confirm(message)&&typeof yes===\"function\"){yes(0)}},prompt:function(options,yes){var text=window.prompt(options&&options.title?options.title:\"请输入内容\",\"\");if(text!==null&&typeof yes===\"function\"){yes(text,0)}}}}
if(!window.AppUI){window.AppUI={escapeHtml:function(value){return String(value==null?"":value).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")},formToObject:function(form){var data={};(new FormData(form)).forEach(function(value,key){if(Object.prototype.hasOwnProperty.call(data,key)){if(!Array.isArray(data[key])){data[key]=[data[key]]}data[key].push(value);return}data[key]=value});return data}}}
if(!window.handleApiRes){window.handleApiRes=function(res,success,fail){if(res&&res.code===0){if(success){success(res.data,res.msg)}return}if(res&&res.code===401){if(fail){fail(res)}return}if(window.layer&&layer.msg){layer.msg((res&&res.msg)||"请求失败")}if(fail){fail(res)}}}
JS;
    echo '<script>' . $fallback . '</script>';
    echo '</body></html>';
}
