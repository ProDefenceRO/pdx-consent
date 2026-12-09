(function(w,d){var C=w.pdxcConfig;w.dataLayer=w.dataLayer||[];function g(){w.dataLayer.push(arguments);}
function read(){var m=d.cookie.match(new RegExp('(?:^|; )'+C.name+'=([^;]*)'));if(!m)return null;try{var o=JSON.parse(decodeURIComponent(m[1]));return o&&o.v===C.v&&o.c?o:null;}catch(e){return null;}}
function mode(c){function s(x){return c&&c[x]?'granted':'denied';}return{ad_storage:s('marketing'),ad_user_data:s('marketing'),ad_personalization:s('marketing'),analytics_storage:s('statistics'),functionality_storage:s('preferences'),personalization_storage:s('preferences'),security_storage:'granted'};}
/* Șterge cookie-urile ale căror nume se potrivesc cu șabloanele date; întoarce numele celor care au dispărut. */
function clear(pats){var names=d.cookie.split(';').map(function(x){return x.split('=')[0].trim();}),host=location.hostname.split('.'),doms=[''],hit=[],i;
for(i=0;i<host.length-1;i++)doms.push('.'+host.slice(i).join('.'));
names.forEach(function(n){if(!n||!pats.some(function(p){return p.slice(-1)==='*'?n.indexOf(p.slice(0,-1))===0:n===p;}))return;hit.push(n);doms.forEach(function(dm){d.cookie=n+'=; Max-Age=0; Path=/'+(dm?'; Domain='+dm:'');});});
if(!hit.length)return hit;var left=d.cookie.split(';').map(function(x){return x.split('=')[0].trim();});return hit.filter(function(n){return left.indexOf(n)<0;});}
var cur=read(),def=mode(null);
/* Fără un acord valabil pentru o categorie, cookie-urile ei nu au ce căuta în browser, nici măcar până la alegere: pot fi rămase de la un acord expirat sau de la o soluție anterioară. */
var swept=[];try{var pats=(C.legacy||[]).slice();(C.cats||[]).forEach(function(k){if(!(cur&&cur.c[k]))pats=pats.concat((C.cookies||{})[k]||[]);});swept=clear(pats);}catch(e){}
def.wait_for_update=500;g('consent','default',def);g('set','ads_data_redaction',!(cur&&cur.c.marketing));if(cur)g('consent','update',mode(cur.c));
w.wp_consent_type='optin';try{d.dispatchEvent(new CustomEvent('wp_consent_type_defined'));}catch(e){}
w.pdxc={read:read,mode:mode,gtag:g,clear:clear,swept:swept,has:function(k){var o=read();return k==='functional'||!!(o&&o.c[k]);}};})(window,document);
