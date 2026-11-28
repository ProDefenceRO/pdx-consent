(function(w,d){var C=w.pdxcConfig;w.dataLayer=w.dataLayer||[];function g(){w.dataLayer.push(arguments);}
function read(){var m=d.cookie.match(new RegExp('(?:^|; )'+C.name+'=([^;]*)'));if(!m)return null;try{var o=JSON.parse(decodeURIComponent(m[1]));return o&&o.v===C.v&&o.c?o:null;}catch(e){return null;}}
function mode(c){function s(x){return c&&c[x]?'granted':'denied';}return{ad_storage:s('marketing'),ad_user_data:s('marketing'),ad_personalization:s('marketing'),analytics_storage:s('statistics'),functionality_storage:s('preferences'),personalization_storage:s('preferences'),security_storage:'granted'};}
var cur=read(),def=mode(null);def.wait_for_update=500;g('consent','default',def);g('set','ads_data_redaction',!(cur&&cur.c.marketing));if(cur)g('consent','update',mode(cur.c));
w.wp_consent_type='optin';try{d.dispatchEvent(new CustomEvent('wp_consent_type_defined'));}catch(e){}
w.pdxc={read:read,mode:mode,gtag:g,has:function(k){var o=read();return k==='functional'||!!(o&&o.c[k]);}};})(window,document);
