/* ============================================================
   app.js — EDIT HERE in VS Code: all screens/logic
   (login, dashboard, reception, doctor, nurse, lab, billing,
   patients, partner, portal, tickets, admin, print, backup).
   Seed/demo data + test catalog live in data.js.
   Styles live in ../css/style.css
   ============================================================ */

"use strict";
const $=id=>document.getElementById(id),esc=s=>String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const today=(o=0)=>{let d=new Date();d.setDate(d.getDate()+o);return d.toISOString().slice(0,10)},uid=()=>Date.now().toString(36)+Math.random().toString(36).slice(2,7),money=n=>"৳"+Number(n||0).toLocaleString("en-IN");

/* Full database version: data lives in MySQL via api/ (same origin).
   DB below is only the in-memory copy loaded from api/state.php. */
let DB=seed();DB.users=[];
let session="",currentUser=null,csrf="",apiError="",view="dashboard",filterDate=today(),query="";
let captchaA=0,captchaB=0,authMode="login",resetToken="",authMsg="";
let publicClinics=[],SAAS=null,editClinicId=null;
async function api(path,opts={}){let{timeoutMs,...rest}=opts;let ctrl=timeoutMs?new AbortController():null;let timer=ctrl?setTimeout(()=>ctrl.abort(),timeoutMs):null;
 try{let r=await fetch(path,{credentials:"same-origin",cache:"no-store",signal:ctrl?ctrl.signal:undefined,headers:{"Content-Type":"application/json","X-CSRF-Token":csrf,...(rest.headers||{})},...rest,headers:{"Content-Type":"application/json","X-CSRF-Token":csrf,...(rest.headers||{})}});
 let d=null;try{d=await r.json()}catch(e){}
 if(d&&d.csrf)csrf=d.csrf;
 if(!r.ok){let err=new Error((d&&d.error)||("API error "+r.status+" - database installed? See README install steps"));err.status=r.status;err.code=d&&d.code;throw err}
 return d}finally{if(timer)clearTimeout(timer)}}
async function newCaptcha(){try{let d=await api("api/auth.php?action=captcha",{timeoutMs:5000});captchaA=d.a;captchaB=d.b;apiError=""}
 catch(e){apiError=e.message;captchaA=0;captchaB=0}}
function botVals(p){return{captcha:Number(($(p+"Cap")||{}).value||0),honeypot:($(p+"Hp")||{}).value||""}}
const SESSION_MS=30*60*1000;let lastTouch=Date.now();
function touchSession(){lastTouch=Date.now()}
function sessionExpired(){return session&&Date.now()-lastTouch>SESSION_MS}
let saveTimer=null;
function save(){clearTimeout(saveTimer);saveTimer=setTimeout(async()=>{
 try{await api("api/state.php",{method:"POST",body:JSON.stringify({state:DB})})}
 catch(e){alert("Save failed / সংরক্ষণ হয়নি: "+e.message)}},250)}
const me=()=>currentUser;
const pname=id=>(DB.patients.find(p=>p.id===id)||{}).name||"-",dname=id=>(DB.doctors.find(d=>d.id===id)||{}).name||"-",tname=id=>(DB.tests.find(t=>t.id===id)||{}).name||"-";
const availTests=()=>DB.tests.filter(t=>t.available),billTotal=b=>Object.values(b.items).reduce((a,x)=>a+Number(x||0),0)-Number(b.discount||0),billPaid=b=>(b.advances||[]).reduce((a,x)=>a+Number(x.amount||0),0);
const PERM={superadmin:["saas","dashboard","reception","doctor","nurse","lab","billing","patients","partner","tickets","admin"],admin:["dashboard","reception","doctor","nurse","lab","billing","patients","partner","tickets","admin"],manager:["dashboard","patients","billing","tickets","partner"],partner:["dashboard","partner","tickets"],doctor:["doctor","patients","tickets","lab"],nurse:["nurse","patients","tickets"],reception:["reception","patients","billing","lab","tickets"],lab:["lab","patients","tickets"],patient:["portal","tickets"]};
const NAV={saas:["👑","SaaS Super Admin"],dashboard:["🏠","Dashboard · ড্যাশবোর্ড"],reception:["🧾","Reception · রিসেপশন"],doctor:["🩺","Doctor · ডাক্তার"],nurse:["👩‍⚕️","Nurse · নার্স"],lab:["🔬","Lab · ল্যাব"],billing:["💳","Billing · বিলিং"],patients:["👥","Patients · রোগী"],partner:["🤝","Partner · পার্টনার"],portal:["📁","My Portal · পোর্টাল"],tickets:["🎫","Tickets · টিকিট"],admin:["⚙️","Admin · অ্যাডমিন"]};


function opts(list,val,label,sel){return list.map(x=>`<option value="${esc(x[val])}" ${x[val]===sel?"selected":""}>${esc(typeof label==="function"?label(x):x[label])}</option>`).join("")}
function patientOpts(sel){return opts(DB.patients,"id",p=>p.name+" · "+p.phone,sel)}
function doctorOpts(sel){return opts(DB.doctors,"id",d=>d.name+" ("+d.spec+")",sel)}
function testOpts(sel){return opts(availTests(),"id",t=>t.name+" - "+money(t.price),sel)}
function render(){if(sessionExpired()){logout();return}let u=me();if(!u)return renderLogin();let allowed=PERM[u.role]||[];if(!allowed.includes(view))view=allowed[0];
let nav=allowed.map(v=>`<button class="${v===view?"active":""}" data-action="go" data-arg="${esc(v)}">${NAV[v][0]} ${NAV[v][1]}</button>`).join("");
$("app").innerHTML=`<div class="layout"><aside class="sidebar"><div class="brand"><div class="logo">+</div><div><h1>${esc(DB.center.name)}</h1><p>${esc(DB.center.bn)}</p></div></div>
<div class="card" style="background:#ffffff18;border:0;color:#fff;margin-bottom:12px"><b>${esc(u.name)}</b><br><span class="badge">${esc(u.role)}</span> <span style="font-size:12px">@${esc(u.username)}</span></div>
<nav class="nav">${nav}</nav><button type="button" class="danger js-logout" style="width:100%;margin-top:14px;position:relative;z-index:60;pointer-events:auto" data-action="logout">Logout · লগআউট</button></aside>
<main class="main"><div class="top"><div><h2>${NAV[view][1]}</h2><p class="muted">${esc(u.name)} · ${esc(u.role)} · ${filterDate}</p></div>
<div style="display:flex;gap:8px;flex-wrap:wrap"><input type="date" style="width:auto" value="${filterDate}" data-change="filterDate"><input style="width:180px" placeholder="Search · খুঁজুন" value="${esc(query)}" data-input="query"><button type="button" class="alt js-logout" style="position:relative;z-index:60;pointer-events:auto" data-action="logout">Logout</button></div></div>
<div id="main"></div></main></div><nav class="bottomNav">${allowed.map(v=>`<button class="${v===view?"active":""}" data-action="go" data-arg="${esc(v)}">${NAV[v][0]}<br>${NAV[v][1].split("·")[0]}</button>`).join("")}</nav>`;
renderMain();bindLogoutButtons()}
function bindLogoutButtons(){document.querySelectorAll(".js-logout").forEach(b=>{if(b.dataset.bound)return;b.dataset.bound="1";
b.addEventListener("click",e=>{e.preventDefault();e.stopPropagation();logout()})})}
function go(v){view=v;render();scrollTo(0,0)}
function renderMain(){let el=$("main");if(!el)return;el.innerHTML=({saas:vSaas,dashboard:vDashboard,reception:vReception,doctor:vDoctor,nurse:vNurse,lab:vLab,billing:vBilling,patients:vPatients,partner:vPartner,portal:vPortal,tickets:vTickets,admin:vAdmin}[view]||vDashboard)()}
function renderLogin(){if(authMode==="forgot")return renderForgot();if(authMode==="reset")return renderReset();$("app").innerHTML=`<div class="loginWrap"><div class="loginBox"><section class="loginHero"><div class="logo">+</div><h1>${esc(DB.center.name)}<br>${esc(DB.center.bn)}</h1>
<p>Reception, doctor visit, nurse update, pathology report, patient portal, partner costing - সব এক সফটওয়্যারে।</p><p style="margin-top:14px">📍 ${esc(DB.center.address)}<br>📞 ${esc(DB.center.phone)}</p></section>
<section class="loginForm"><h2>Login · লগইন</h2><p class="muted">Admin-provided ID and password দিয়ে প্রবেশ করুন।</p><br>
<label>User ID</label><input id="liUser" autocomplete="username" maxlength="40"><input class="hp" id="liHp" tabindex="-1" autocomplete="off" aria-hidden="true"><br><label>Password</label><input id="liPass" type="password" autocomplete="current-password"><br>
<label>Bot check · ${captchaA} + ${captchaB} = ?</label><input id="liCap" inputmode="numeric" autocomplete="off"><br><button style="width:100%" data-action="doLogin">Login · প্রবেশ করুন</button><p id="liErr" style="color:#b91c1c;margin:8px 0"></p><p style="margin:4px 0 10px"><a href="#" data-action="showForgot">Forgot password? · পাসওয়ার্ড ভুলে গেছেন?</a></p>${authMsg?`<p style="color:#047857;margin:8px 0"><b>${esc(authMsg)}</b></p>`:""}
<div class="social"><button data-action="social" data-arg="Google">G &nbsp;Sign in with Google</button><button data-action="social" data-arg="Facebook">f &nbsp;Sign in with Facebook</button></div>
<p class="muted" style="font-size:12px;margin:7px 0">Google/Facebook: OAuth app keys config/config.php-তে বসালে real login হবে (README দেখুন)।</p>${apiError?`<p style="color:#b91c1c"><b>Database/API not ready:</b> ${esc(apiError)}<br>Admin: hPanel-এ MySQL database বানিয়ে config/config.php পূরণ করে install.php?key=... খুলুন।</p>`:""}
<h3 style="margin-top:14px">Demo accounts · ডেমো অ্যাকাউন্ট</h3><div class="demo">${[["superadmin","super123"],["admin","admin123"],["doctor","doctor123"],["nurse","nurse123"],["reception","reception123"],["lab","lab123"],["partner","partner123"],["patient","patient123"],["manager","manager123"]].map(u=>`<button data-action="fillLogin" data-user="${u[0]}" data-pass="${u[1]}"><b>${u[0]}</b><br>${u[0]} / ${u[1]}</button>`).join("")}</div>
<hr style="margin:18px 0;border:0;border-top:1px solid var(--line)"><h3>New patient signup · নতুন রোগীর অ্যাকাউন্ট</h3><br>
<label>Clinic / Diagnostic Center · ক্লিনিক নির্বাচন করুন</label><select id="suClinic">${publicClinics.map(c=>`<option value="${esc(c.slug)}">${esc(c.name)}</option>`).join("")||'<option value="">City Diagnostic & Clinic</option>'}</select><br>
<div class="grid g2"><div><label>Full name</label><input id="suName"></div><div><label>Mobile</label><input id="suPhone"></div><div><label>Email (for password reset)</label><input id="suEmail" type="email" autocomplete="email"></div><div><label>User ID</label><input id="suUser"></div><div><label>Password</label><input id="suPass" type="password" autocomplete="new-password"></div></div><br>
<input class="hp" id="suHp" tabindex="-1" autocomplete="off" aria-hidden="true"><label>Bot check · ${captchaA} + ${captchaB} = ?</label><input id="suCap" inputmode="numeric" autocomplete="off"><br><button class="navy" style="width:100%" data-action="signup">Create account · অ্যাকাউন্ট খুলুন</button></section></div></div>`}

function authShell(title,body){$("app").innerHTML=`<div class="loginWrap"><div class="loginBox"><section class="loginHero"><div class="logo">+</div><h1>${esc(DB.center.name)}<br>${esc(DB.center.bn)}</h1>
<p>Reception, doctor visit, nurse update, pathology report, patient portal, partner costing - সব এক সফটওয়্যারে।</p><p style="margin-top:14px">📍 ${esc(DB.center.address)}<br>📞 ${esc(DB.center.phone)}</p></section>
<section class="loginForm"><h2>${title}</h2>${body}</section></div></div>`}
function renderForgot(){authShell("Forgot password · পাসওয়ার্ড ভুলে গেছেন",`<p class="muted">আপনার User ID বা email দিন। অ্যাকাউন্টে email দেওয়া থাকলে ১ ঘণ্টার জন্য একটি reset link সেই email-এ পাঠানো হবে। Email দেওয়া না থাকলে Admin-এর সঙ্গে যোগাযোগ করুন।</p><br>
<label>User ID or Email</label><input id="fpUser" autocomplete="username" maxlength="190"><input class="hp" id="fpHp" tabindex="-1" autocomplete="off" aria-hidden="true"><br>
<label>Bot check · ${captchaA} + ${captchaB} = ?</label><input id="fpCap" inputmode="numeric" autocomplete="off"><br>
<button style="width:100%" data-action="requestReset">Send reset link · Reset link পাঠান</button>
<p id="fpMsg" style="margin:10px 0;color:#047857">${esc(authMsg)}</p>
<p><a href="#" data-action="backToLogin">← Back to login · Login-এ ফিরুন</a></p>`)}
function renderReset(){authShell("Set new password · নতুন পাসওয়ার্ড দিন",`<p class="muted">নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে। পাসওয়ার্ড বদলালে আগের সব login session বন্ধ হয়ে যাবে।</p><br>
<label>New password</label><input id="rsPass" type="password" autocomplete="new-password"><input class="hp" id="rsHp" tabindex="-1" autocomplete="off" aria-hidden="true"><br>
<label>Confirm new password</label><input id="rsPass2" type="password" autocomplete="new-password"><br>
<button style="width:100%" data-action="doReset">Change password · পাসওয়ার্ড বদলান</button>
<p id="rsMsg" style="margin:10px 0;color:#b91c1c">${esc(authMsg)}</p>
<p><a href="#" data-action="backToLogin">← Back to login · Login-এ ফিরুন</a></p>`)}
async function showForgot(e){if(e)e.preventDefault();authMode="forgot";authMsg="";await newCaptcha();renderLogin()}
async function backToLogin(e){if(e)e.preventDefault();authMode="login";resetToken="";history.replaceState(null,"",location.pathname);await newCaptcha();renderLogin()}
async function requestReset(){try{let d=await api("api/password.php?action=request",{method:"POST",body:JSON.stringify({identifier:$("fpUser").value.trim(),...botVals("fp")})});
authMsg=d.message||"If an account exists, a reset link has been sent.";await newCaptcha();renderLogin()}
catch(e){authMsg=e.message;await newCaptcha();renderLogin()}}
async function doReset(){let pass=$("rsPass").value,confirm=$("rsPass2").value;
if(pass.length<6){$("rsMsg").textContent="Password must be at least 6 characters · পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে";return}
if(pass!==confirm){$("rsMsg").textContent="Passwords do not match · দুই পাসওয়ার্ড মিলছে না";return}
try{let d=await api("api/password.php?action=reset",{method:"POST",body:JSON.stringify({token:resetToken,password:pass,confirm:confirm,honeypot:$("rsHp").value||""})});
authMode="login";resetToken="";authMsg=d.message||"Password changed. Please login.";history.replaceState(null,"",location.pathname);await newCaptcha();renderLogin()}
catch(e){$("rsMsg").textContent=e.message}}
function fillLogin(u,p){$("liUser").value=u;$("liPass").value=p}
function social(n){let c=($("suClinic")||{}).value||"";location.href="api/oauth.php?provider="+n.toLowerCase()+(c?"&clinic="+encodeURIComponent(c):"")}
async function doLogin(){try{let d=await api("api/auth.php?action=login",{method:"POST",body:JSON.stringify({username:$("liUser").value.trim(),password:$("liPass").value,...botVals("li")})});
loggingOut=false;logoutStartedAt=0;currentUser=d.user;session=d.user.username;touchSession();await loadState();view=(PERM[currentUser.role]||["dashboard"])[0];render()}
catch(e){authMsg="";await newCaptcha();renderLogin();let el=$("liErr");
 if(el){el.textContent=(e.code==="subscription_paused"||e.code==="subscription_expired"?"⏸ ":"")+e.message;
  if(e.code==="subscription_paused"||e.code==="subscription_expired"){el.style.background="#fef3c7";el.style.border="1px solid #f59e0b";el.style.padding="10px";el.style.borderRadius="8px";el.style.fontWeight="700"}}}}
let loggingOut=false,logoutStartedAt=0;
async function logout(){
 // Guard only against double-click within 3s; a stuck flag can NEVER
 // permanently disable logout (previous bug: loggingOut stayed true
 // while the post-logout captcha fetch hung with no timeout, so after
 // a fresh login every Logout click silently returned).
 if(loggingOut&&Date.now()-logoutStartedAt<3000)return;
 loggingOut=true;logoutStartedAt=Date.now();
 let token=csrf;
 try{clearTimeout(saveTimer)}catch(e){}
 // 1) UI FIRST, synchronously: clear state + show login immediately,
 //    before any network call. Click always visibly works, even if
 //    the server is slow, session-locked, or unreachable.
 session="";currentUser=null;SAAS=null;try{DB=seed();DB.users=[]}catch(e){}
 view="dashboard";query="";authMode="login";
 authMsg="Logged out \u00b7 \u09b2\u0997\u0986\u0989\u099f \u09b9\u09af\u09bc\u09c7\u099b\u09c7\u0964 \u0986\u09ac\u09be\u09b0 login \u0995\u09b0\u09c1\u09a8\u0964";
 csrf="";
 try{renderLogin()}catch(e){try{$("app").innerHTML="<p style=\"padding:20px\">Logged out. <a href=\"./\">Login</a></p>"}catch(e2){}}
 // 2) Server logout in background (POST + CSRF, keepalive so it
 //    completes even if user navigates). Retry once on stale CSRF.
 try{
  let post=t=>fetch("api/auth.php?action=logout",{method:"POST",credentials:"same-origin",cache:"no-store",keepalive:true,
   headers:{"Content-Type":"application/json","X-CSRF-Token":t},body:JSON.stringify({csrf:t})});
  let r=await post(token);
  if(r.status===419){let d=null;try{d=await r.json()}catch(e){}
   if(d&&d.csrf){csrf=d.csrf;await post(d.csrf)}}
 }catch(e){/* UI already logged out; server session expires on its own */}
 // 3) Fresh captcha for next login (timed out at 5s inside newCaptcha).
 try{await newCaptcha()}catch(e){}
 if(!currentUser){try{renderLogin()}catch(e){}}
 loggingOut=false;logoutStartedAt=0}
async function signup(){try{let d=await api("api/auth.php?action=signup",{method:"POST",body:JSON.stringify({name:$("suName").value.trim(),phone:$("suPhone").value.trim(),email:$("suEmail").value.trim(),username:$("suUser").value.trim(),password:$("suPass").value,clinicSlug:($("suClinic")||{}).value||"",...botVals("su")})});
loggingOut=false;logoutStartedAt=0;currentUser=d.user;session=d.user.username;touchSession();await loadState();view="portal";render()}catch(e){alert(e.message);await newCaptcha();render()}}
function dayBills(d=filterDate){return DB.bills.filter(b=>b.date===d)}function dayExp(d=filterDate){return DB.expenses.filter(e=>e.date===d)}
function subBanner(){let c=DB.clinic;if(!c)return"";let u=me();
if(u.role==="superadmin")return `<div class="notice">👑 <b>Super Admin</b> viewing clinic: <b>${esc(c.name)}</b> (${esc(c.planType)}, ${esc(c.computedStatus)}) - SaaS section থেকে clinic switch/pause/billing করুন।</div>`;
if(c.planType==="permanent")return `<div class="notice">✅ <b>Permanent access</b> · স্থায়ী অ্যাক্সেস - কোনো মাসিক বিল নেই। Clinic: ${esc(c.name)}</div>`;
return `<div class="notice">🧾 <b>Subscription:</b> ${esc(c.name)} · Plan: ${esc(c.planType)} · Monthly fee: ${money(c.monthlyFee)} · Paid until / Next due: <b>${esc(c.paidUntil||c.nextDueDate||"-")}</b> · Status: <b>${esc(c.computedStatus)}</b><br><span class="muted">বিল না দিলে মেয়াদ শেষে software pause হয়ে যাবে। Plan/pause শুধু Super Admin বদলাতে পারবেন।</span></div>`}
function vDashboard(){let bills=dayBills(),inc=bills.reduce((a,b)=>a+billPaid(b),0),exp=dayExp().reduce((a,e)=>a+Number(e.amount),0),due=DB.bills.reduce((a,b)=>a+Math.max(0,billTotal(b)-billPaid(b)),0);
let cards=[["Today Income · আজকের আয়",money(inc)],["Today Expense · আজকের ব্যয়",money(exp)],["Today Profit · আজকের লাভ",money(inc-exp)],["Patients Today · আজকের রোগী",DB.visits.filter(v=>v.date===filterDate).length],["Pending Reports",DB.reports.filter(r=>r.status==="pending").length],["Open Tickets",DB.tickets.filter(t=>t.status==="open").length],["Total Due · মোট বাকি",money(due)],["Hard Copy Ready",DB.reports.filter(r=>r.hardcopy==="ready").length]];
return `${subBanner()}<div class="grid g4">${cards.map(c=>`<div class="card"><p class="muted">${c[0]}</p><p class="big">${c[1]}</p></div>`).join("")}</div><br>
<div class="grid g2"><div class="card"><h3>Doctor serial today · আজকের ডাক্তার সিরিয়াল</h3>${DB.doctors.map(d=>`<p>${esc(d.name)} - <b>${DB.visits.filter(v=>v.date===filterDate&&v.doctorId===d.id).length}</b> patients</p>`).join("")}</div>
<div class="card"><h3>Expense breakdown · ব্যয়ের হিসাব</h3>${dayExp().map(e=>`<p>${esc(e.cat)}: <b>${money(e.amount)}</b> <span class="muted">${esc(e.note)}</span></p>`).join("")||'<p class="muted">No expense</p>'}</div></div>`}
function vReception(){let list=DB.visits.filter(v=>v.date===filterDate&&(!query||pname(v.patientId).toLowerCase().includes(query.toLowerCase())));
return `<div class="grid g2"><div class="card"><h3>New patient + token · নতুন রোগী ও টোকেন</h3><div class="grid g2">
<div><label>Name · নাম</label><input id="rpName"></div><div><label>Mobile</label><input id="rpPhone"></div><div><label>Age</label><input id="rpAge" type="number"></div>
<div><label>Gender</label><select id="rpGender"><option>Male</option><option>Female</option><option>Other</option></select></div>
<div><label>Doctor · ডাক্তার</label><select id="rpDoctor">${doctorOpts()}</select></div>
<div><label>Referred by partner</label><select id="rpPartner"><option value="">None</option>${opts(DB.partners,"id","name")}</select></div></div>
<br><label>Problem · সমস্যা</label><input id="rpProblem"><br><button data-action="createToken">Create token · টোকেন তৈরি করুন</button></div>
<div class="card"><h3>Hard copy ready · হার্ড কপি প্রস্তুত</h3>${DB.reports.filter(r=>["ready","receive-requested"].includes(r.hardcopy)).map(r=>`<p><b>${esc(pname(r.patientId))}</b> - ${esc(tname(r.testId))} <span class="badge amber">${esc(r.hardcopy)}</span> <button class="small alt" data-action="setHardcopy" data-id="${esc(r.id)}" data-arg="delivered">Delivered</button></p>`).join("")||'<p class="muted">None</p>'}</div></div><br>
<div class="card"><h3>Today serial list · আজকের সিরিয়াল (${filterDate})</h3><div class="twrap"><table><tr><th>Doctor</th><th>Serial</th><th>Patient</th><th>Problem</th><th>Status</th><th>Action</th></tr>
${list.map(v=>`<tr><td>${esc(dname(v.doctorId))}</td><td><b>${v.serial}</b></td><td>${esc(pname(v.patientId))}</td><td>${esc(v.problem)}</td><td><span class="badge">${esc(v.status)}</span></td><td><button class="small" data-action="printToken" data-id="${esc(v.id)}">Print A5 Token</button></td></tr>`).join("")}</table></div></div>`}
function createToken(){let name=$("rpName").value.trim();if(!name)return alert("Patient name required");let pid=uid(),doc=$("rpDoctor").value;
DB.patients.push({id:pid,name,phone:$("rpPhone").value,age:$("rpAge").value,gender:$("rpGender").value,blood:"",address:"",referredBy:$("rpPartner").value});
let serial=DB.visits.filter(v=>v.date===today()&&v.doctorId===doc).length+1,vid=uid();
DB.visits.push({id:vid,date:today(),patientId:pid,doctorId:doc,serial,problem:$("rpProblem").value,diagnosis:"",prescription:"",followUp:"",status:"waiting",fee:(DB.doctors.find(d=>d.id===doc)||{}).fee||0});
save();filterDate=today();render();printToken(vid)}
function printToken(id){let v=DB.visits.find(x=>x.id===id),p=DB.patients.find(x=>x.id===v.patientId)||{};
$("printArea").innerHTML=`<div class="a5"><h1>${esc(DB.center.name)}</h1><p style="text-align:center">${esc(DB.center.bn)}<br>${esc(DB.center.address)} · ${esc(DB.center.phone)}</p><hr><h2 style="text-align:center;margin-top:14px">Patient Token · রোগীর টোকেন</h2><div class="tokenNo">${v.serial}</div>
<table><tr><td><b>Date</b></td><td>${v.date}</td></tr><tr><td><b>Doctor</b></td><td>${esc(dname(v.doctorId))}</td></tr><tr><td><b>Patient</b></td><td>${esc(p.name)}</td></tr><tr><td><b>Mobile</b></td><td>${esc(p.phone)}</td></tr><tr><td><b>Problem</b></td><td>${esc(v.problem)}</td></tr><tr><td><b>Visit Fee</b></td><td>${money(v.fee)}</td></tr></table><p style="margin-top:18px">Please wait for your serial. · অনুগ্রহ করে আপনার সিরিয়ালের জন্য অপেক্ষা করুন।</p></div>`;print()}
function setHardcopy(id,s){let r=DB.reports.find(x=>x.id===id);r.hardcopy=s;if(s==="delivered")r.status="delivered";save();render()}
function vDoctor(){let u=me(),docId=u.role==="doctor"?u.doctorId:"",visits=DB.visits.filter(v=>(!docId||v.doctorId===docId)&&v.date===filterDate);
let myPatients=[...new Set(DB.visits.filter(v=>!docId||v.doctorId===docId).map(v=>v.patientId))];
let tickets=DB.tickets.filter(t=>!docId||t.doctorId===docId);
return `${tickets.filter(t=>t.status==="open").length?`<div class="notice">🚨 <b>${tickets.filter(t=>t.status==="open").length} open emergency/ticket</b> - Tickets section-এ দেখুন।</div>`:""}
<div class="grid g2"><div class="card"><h3>Doctor visit · ডাক্তারের চেকআপ</h3><label>Patient</label><select id="dvPatient">${patientOpts()}</select><br>
<label>Diagnosis · রোগ নির্ণয়</label><input id="dvDiag"><br><label>Prescription / medicine · ওষুধ</label><textarea id="dvRx"></textarea><br>
<label>Order tests (selection) · টেস্ট নির্বাচন</label><select id="dvTests" multiple size="6">${testOpts()}</select><p class="muted">একাধিক টেস্ট select করা যাবে।</p><br>
<div class="grid g2"><div><label>Follow-up date</label><input id="dvFollow" type="date"></div><div><label>Visit fee</label><input id="dvFee" type="number" value="700"></div></div><br>
<button data-action="saveVisit">Save visit · সংরক্ষণ করুন</button></div>
<div class="card"><h3>My patients · আমার রোগী (${myPatients.length})</h3>${myPatients.map(pid=>{let vs=DB.visits.filter(v=>v.patientId===pid),last=vs[vs.length-1];return `<p><b>${esc(pname(pid))}</b> <span class="badge">${esc(last.status)}</span><br><span class="muted">Follow-up: ${esc(last.followUp||"-")} · ${esc(last.diagnosis||last.problem)}</span></p>`}).join("")}</div></div><br>
<div class="card"><h3>Visits ${filterDate}</h3><div class="twrap"><table><tr><th>Serial</th><th>Patient</th><th>Doctor</th><th>Diagnosis</th><th>Prescription</th><th>Follow-up</th><th>Status</th></tr>
${visits.map(v=>`<tr><td>${v.serial}</td><td>${esc(pname(v.patientId))}</td><td>${esc(dname(v.doctorId))}</td><td>${esc(v.diagnosis)}</td><td>${esc(v.prescription)}</td><td>${esc(v.followUp)}</td><td><span class="badge">${esc(v.status)}</span></td></tr>`).join("")}</table></div></div>`}
function saveVisit(){let u=me(),pid=$("dvPatient").value,docId=u.role==="doctor"?u.doctorId:(DB.visits.find(v=>v.patientId===pid)||{}).doctorId||"d1";
let v=DB.visits.find(x=>x.patientId===pid&&x.date===today()&&x.doctorId===docId);
if(!v){v={id:uid(),date:today(),patientId:pid,doctorId:docId,serial:DB.visits.filter(x=>x.date===today()&&x.doctorId===docId).length+1,problem:""};DB.visits.push(v)}
v.diagnosis=$("dvDiag").value;v.prescription=$("dvRx").value;v.followUp=$("dvFollow").value;v.fee=Number($("dvFee").value||0);v.status="checked";
[...$("dvTests").selectedOptions].forEach(o=>DB.reports.push({id:uid(),date:today(),patientId:pid,testId:o.value,result:"",remark:"",status:"pending",hardcopy:"not-ready",doctorId:docId}));
save();render();alert("Visit saved. Soft copy patient portal-এ চলে গেছে।")}


function vNurse(){let u=me(),mine=DB.admissions.filter(a=>u.role!=="nurse"||a.nurseId===u.nurseId);
return `<div class="grid g3"><div class="card"><p class="muted">My patients · আমার রোগী</p><p class="big">${mine.length}</p></div><div class="card"><p class="muted">Beds</p><p class="big">${mine.filter(a=>a.bed).length}</p></div><div class="card"><p class="muted">Cabins</p><p class="big">${mine.filter(a=>a.cabin).length}</p></div></div><br>
<div class="card"><h3>Bed / cabin patients · বেড ও কেবিনের রোগী</h3><div class="twrap"><table><tr><th>Bed/Cabin</th><th>Patient</th><th>Doctor</th><th>Current condition</th><th>Medicine / saline / care</th></tr>
${mine.map(a=>`<tr><td><b>${esc(a.bed||a.cabin)}</b></td><td>${esc(pname(a.patientId))}</td><td>${esc(dname(a.doctorId))}</td><td>${esc(a.condition)}</td><td>${esc(a.care)}</td></tr>`).join("")}</table></div></div><br>
<div class="grid g2"><div class="card"><h3>Daily update from phone · প্রতিদিনের আপডেট</h3><label>Patient</label><select id="nuPatient">${patientOpts()}</select><br>
<div class="grid g2"><div><label>Shift</label><select id="nuShift"><option>Morning</option><option>Evening</option><option>Night</option></select></div><div><label>Vitals</label><input id="nuVitals" placeholder="BP, Temp, Pulse, SpO2"></div></div><br>
<label>Task done · সম্পন্ন কাজ</label><input id="nuTask"><br><label>Note</label><textarea id="nuNote"></textarea><br><button data-action="saveNurse">Submit update</button></div>
<div class="card"><h3>Updates ${filterDate}</h3>${DB.nurseUpdates.filter(n=>n.date===filterDate).map(n=>`<p><b>${esc(pname(n.patientId))}</b> · ${esc(n.shift)}<br>${esc(n.vitals)}<br><span class="muted">${esc(n.task)} - ${esc(n.note)}</span></p><hr style="border:0;border-top:1px solid var(--line);margin:8px 0">`).join("")||'<p class="muted">No update</p>'}</div></div>`}
function saveNurse(){let u=me();DB.nurseUpdates.push({id:uid(),date:today(),nurseId:u.nurseId||"n1",patientId:$("nuPatient").value,shift:$("nuShift").value,vitals:$("nuVitals").value,task:$("nuTask").value,note:$("nuNote").value});save();filterDate=today();render()}
function vLab(){let list=DB.reports.filter(r=>r.date===filterDate&&(!query||pname(r.patientId).toLowerCase().includes(query.toLowerCase())));
return `<div class="grid g2"><div class="card"><h3>Create report · রিপোর্ট তৈরি</h3><label>Patient</label><select id="lrPatient">${patientOpts()}</select><br>
<label>Test (selection only) · টেস্ট নির্বাচন</label><select id="lrTest">${testOpts()}</select><p class="muted">শুধু Admin-এর tick করা available test দেখাচ্ছে (${availTests().length}/${DB.tests.length})।</p><br>
<label>Result</label><input id="lrResult"><br><label>Remark / impression</label><textarea id="lrRemark"></textarea><br>
<label>Status</label><select id="lrStatus"><option>pending</option><option>ready</option><option>delivered</option></select><br><button data-action="saveReport">Save report</button></div>
<div class="card"><h3>Available test list · উপলব্ধ টেস্ট</h3><div class="twrap"><table><tr><th>Test</th><th>Price</th><th>Reference</th></tr>${availTests().map(t=>`<tr><td>${esc(t.name)}</td><td>${money(t.price)}</td><td>${esc(t.ref)}</td></tr>`).join("")}</table></div></div></div><br>
<div class="card"><h3>Reports ${filterDate}</h3><div class="twrap"><table><tr><th>Patient</th><th>Test</th><th>Result</th><th>Status</th><th>Hard copy</th><th>Action</th></tr>
${list.map(r=>`<tr><td>${esc(pname(r.patientId))}</td><td>${esc(tname(r.testId))}</td><td>${esc(r.result)}<br><span class="muted">${esc(r.remark)}</span></td><td><span class="badge ${r.status==="pending"?"amber":""}">${esc(r.status)}</span></td><td><span class="badge blue">${esc(r.hardcopy)}</span></td>
<td><button class="small alt" data-action="setHardcopy" data-id="${esc(r.id)}" data-arg="ready">Hard copy ready</button> <button class="small" data-action="printReport" data-id="${esc(r.id)}">Print</button></td></tr>`).join("")}</table></div></div>`}
function saveReport(){let st=$("lrStatus").value;DB.reports.push({id:uid(),date:today(),patientId:$("lrPatient").value,testId:$("lrTest").value,result:$("lrResult").value,remark:$("lrRemark").value,status:st,hardcopy:st==="ready"?"ready":"not-ready",doctorId:""});save();filterDate=today();render()}
function printReport(id){let r=DB.reports.find(x=>x.id===id),t=DB.tests.find(x=>x.id===r.testId)||{},p=DB.patients.find(x=>x.id===r.patientId)||{};
$("printArea").innerHTML=`<div class="sheet"><h1>${esc(DB.center.name)}</h1><p style="text-align:center">${esc(DB.center.bn)}<br>${esc(DB.center.address)} · ${esc(DB.center.phone)}</p><hr><h2 style="text-align:center;margin:12px">Pathology Report</h2>
<table><tr><td><b>Patient</b></td><td>${esc(p.name)}</td><td><b>Date</b></td><td>${r.date}</td></tr><tr><td><b>Age/Gender</b></td><td>${esc(p.age)} / ${esc(p.gender)}</td><td><b>Doctor</b></td><td>${esc(dname(r.doctorId))}</td></tr></table><br>
<table><tr><th>Test</th><th>Result</th><th>Reference</th><th>Remark</th></tr><tr><td>${esc(t.name)}</td><td><b>${esc(r.result)}</b></td><td>${esc(t.ref)}</td><td>${esc(r.remark)}</td></tr></table><p style="margin-top:36px">Verified by Lab Technologist __________________</p></div>`;print()}
const BILL_FIELDS=[["test","Total test cost · টেস্টের খরচ"],["medicineInjection","Nurse medicine/injection pushed"],["medicineBought","Medicine bought separately for patient"],["bed","Bed / cabin costing"],["aya","Bua/Aya bill / bakshish"],["nurseCost","Separate nurse cost"],["doctorCost","Doctor cost"],["other","Other cost"]];
function vBilling(){return `<div class="grid g2"><div class="card"><h3>New bill · নতুন বিল</h3><label>Patient</label><select id="blPatient">${patientOpts()}</select><br>
<div class="grid g2">${BILL_FIELDS.map(f=>`<div><label>${f[1]}</label><input id="bl_${f[0]}" type="number" value="0"></div>`).join("")}
<div><label>Discount · ছাড়</label><input id="blDiscount" type="number" value="0"></div><div><label>Advance amount</label><input id="blAdv" type="number" value="0"></div>
<div><label>Advance method</label><select id="blMethod"><option>Cash</option><option>bKash</option><option>Nagad</option><option>Bank</option><option>Card</option></select></div>
<div><label>Advance date/time</label><input id="blWhen" value="${today()}"></div></div><br><button data-action="saveBill">Save bill</button></div>
<div class="card"><h3>Expense entry · ব্যয়</h3><label>Category</label><input id="exCat"><br><label>Amount</label><input id="exAmt" type="number"><br><label>Note</label><input id="exNote"><br><button class="navy" data-action="saveExpense">Save expense</button>
<hr style="margin:14px 0;border:0;border-top:1px solid var(--line)"><h3>Daily closing ${filterDate}</h3><p>Income: <b>${money(dayBills().reduce((a,b)=>a+billPaid(b),0))}</b></p><p>Expense: <b>${money(dayExp().reduce((a,e)=>a+Number(e.amount),0))}</b></p></div></div><br>
<div class="card"><h3>Bills ${filterDate}</h3><div class="twrap"><table><tr><th>Patient</th><th>Total</th><th>Paid / Advance</th><th>Due</th><th>Action</th></tr>
${dayBills().map(b=>`<tr><td>${esc(pname(b.patientId))}</td><td>${money(billTotal(b))}</td><td>${money(billPaid(b))}</td><td><b>${money(Math.max(0,billTotal(b)-billPaid(b)))}</b></td><td><button class="small" data-action="printBill" data-id="${esc(b.id)}">Print receipt</button></td></tr>`).join("")}</table></div></div>`}
function saveBill(){let items={};BILL_FIELDS.forEach(f=>items[f[0]]=Number($("bl_"+f[0]).value||0));let adv=Number($("blAdv").value||0);
DB.bills.push({id:uid(),date:today(),patientId:$("blPatient").value,items,discount:Number($("blDiscount").value||0),advances:adv?[{amount:adv,method:$("blMethod").value,when:$("blWhen").value}]:[]});save();filterDate=today();render()}
function saveExpense(){DB.expenses.push({id:uid(),date:today(),cat:$("exCat").value||"Other",amount:Number($("exAmt").value||0),note:$("exNote").value});save();filterDate=today();render()}
function printBill(id){let b=DB.bills.find(x=>x.id===id),p=DB.patients.find(x=>x.id===b.patientId)||{},sub=Object.values(b.items).reduce((a,x)=>a+Number(x||0),0);
$("printArea").innerHTML=`<div class="sheet"><h1>${esc(DB.center.name)}</h1><p style="text-align:center">${esc(DB.center.bn)}<br>${esc(DB.center.address)} · ${esc(DB.center.phone)}</p><hr><h2 style="text-align:center;margin:12px">Billing Receipt · বিলের রসিদ</h2>
<p><b>Patient:</b> ${esc(p.name)} &nbsp; <b>Mobile:</b> ${esc(p.phone)} &nbsp; <b>Date:</b> ${b.date}</p><br>
<table><tr><th>Details</th><th>Amount</th></tr>${BILL_FIELDS.map(f=>`<tr><td>${f[1]}</td><td>${money(b.items[f[0]])}</td></tr>`).join("")}
<tr><td><b>Subtotal</b></td><td><b>${money(sub)}</b></td></tr><tr><td>Discount</td><td>-${money(b.discount)}</td></tr><tr><td><b>Grand Total</b></td><td><b>${money(billTotal(b))}</b></td></tr></table><br>
<h3>Advance / payment details</h3><table><tr><th>Amount</th><th>How paid</th><th>When paid</th></tr>${(b.advances||[]).map(a=>`<tr><td>${money(a.amount)}</td><td>${esc(a.method)}</td><td>${esc(a.when)}</td></tr>`).join("")||'<tr><td colspan="3">No advance</td></tr>'}
<tr><td><b>Total Paid</b></td><td colspan="2"><b>${money(billPaid(b))}</b></td></tr><tr><td><b>Due</b></td><td colspan="2"><b>${money(Math.max(0,billTotal(b)-billPaid(b)))}</b></td></tr></table>
<p style="margin-top:28px">Received by __________________ &nbsp;&nbsp; Patient signature __________________</p></div>`;print()}
function vPatients(){let list=DB.patients.filter(p=>!query||p.name.toLowerCase().includes(query.toLowerCase())||String(p.phone).includes(query));
return `<div class="card"><h3>Patients · রোগী (${list.length})</h3><div class="twrap"><table><tr><th>Name</th><th>Mobile</th><th>Age/Gender</th><th>Visits</th><th>Reports</th><th>Due</th><th>Contact</th></tr>
${list.map(p=>{let due=DB.bills.filter(b=>b.patientId===p.id).reduce((a,b)=>a+Math.max(0,billTotal(b)-billPaid(b)),0);return `<tr><td><b>${esc(p.name)}</b><br><span class="muted">${esc(p.address)}</span></td><td>${esc(p.phone)}</td><td>${esc(p.age)} / ${esc(p.gender)}</td><td>${DB.visits.filter(v=>v.patientId===p.id).length}</td><td>${DB.reports.filter(r=>r.patientId===p.id).length}</td><td>${money(due)}</td><td><a href="https://wa.me/88${esc(String(p.phone).replace(/\D/g,""))}" target="_blank" rel="noopener noreferrer">WhatsApp</a></td></tr>`}).join("")}</table></div></div>`}


function partnerStats(pid){let pts=DB.patients.filter(p=>p.referredBy===pid),bills=DB.bills.filter(b=>pts.some(p=>p.id===b.patientId)&&b.date===filterDate);
let income=bills.reduce((a,b)=>a+billPaid(b),0),discount=bills.reduce((a,b)=>a+Number(b.discount||0),0),rate=(DB.partners.find(p=>p.id===pid)||{}).rate||0;
return{pts,bills,income,discount,commission:Math.round(income*rate/100),rate}}
function vPartner(){let u=me(),list=u.role==="partner"?DB.partners.filter(p=>p.id===u.partnerId):DB.partners;
let inc=dayBills().reduce((a,b)=>a+billPaid(b),0),exp=dayExp().reduce((a,e)=>a+Number(e.amount),0);
return `<div class="grid g3"><div class="card"><p class="muted">Daily income ${filterDate}</p><p class="big">${money(inc)}</p></div><div class="card"><p class="muted">Daily expense</p><p class="big">${money(exp)}</p></div><div class="card"><p class="muted">Daily profit</p><p class="big">${money(inc-exp)}</p></div></div><br>
${list.map(pa=>{let s=partnerStats(pa.id);return `<div class="card" style="margin-bottom:12px"><h3>${esc(pa.name)} · Commission ${s.rate}%</h3>
<div class="grid g4"><div><p class="muted">Referred patients</p><p class="big">${s.pts.length}</p></div><div><p class="muted">Today referred income</p><p class="big">${money(s.income)}</p></div><div><p class="muted">My commission</p><p class="big">${money(s.commission)}</p></div><div><p class="muted">Discount given</p><p class="big">${money(s.discount)}</p></div></div>
<p style="margin-top:10px">${s.pts.map(p=>`<span class="badge blue">${esc(p.name)}</span>`).join(" ")}</p></div>`}).join("")}`}
function vPortal(){let u=me(),pid=u.patientId,p=DB.patients.find(x=>x.id===pid)||{},reports=DB.reports.filter(r=>r.patientId===pid),visits=DB.visits.filter(v=>v.patientId===pid);
let ready=reports.filter(r=>r.hardcopy==="ready");
return `${ready.length?`<div class="notice">🔔 <b>Hard copy ready:</b> ${ready.map(r=>esc(tname(r.testId))).join(", ")} - reception থেকে সংগ্রহ করুন।</div>`:""}
<div class="card"><h3>${esc(p.name)}</h3><p class="muted">${esc(p.phone)} · ${esc(p.address)} · Blood: ${esc(p.blood||"-")}</p></div><br>
<div class="grid g2"><div class="card"><h3>My test reports · আমার টেস্ট রিপোর্ট</h3>${reports.map(r=>`<p><b>${esc(tname(r.testId))}</b> <span class="badge">${esc(r.status)}</span><br>Result: ${esc(r.result||"Pending")}<br><span class="muted">${r.date} · Hard copy: ${esc(r.hardcopy)}</span>
${r.hardcopy==="ready"?`<br><button class="small" data-action="setHardcopy" data-id="${esc(r.id)}" data-arg="receive-requested">Receive request · গ্রহণের অনুরোধ</button>`:""} <button class="small alt" data-action="printReport" data-id="${esc(r.id)}">Print soft copy</button></p><hr style="border:0;border-top:1px solid var(--line);margin:9px 0">`).join("")||'<p class="muted">No report</p>'}</div>
<div class="card"><h3>Doctor diagnosis & prescription</h3>${visits.map(v=>`<p><b>${esc(dname(v.doctorId))}</b> · ${v.date}<br>Diagnosis: ${esc(v.diagnosis||"-")}<br>Medicine: ${esc(v.prescription||"-")}<br><span class="muted">Follow-up: ${esc(v.followUp||"-")} · Status: ${esc(v.status)}</span></p><hr style="border:0;border-top:1px solid var(--line);margin:9px 0">`).join("")||'<p class="muted">No visit</p>'}
<button class="danger" data-action="go" data-arg="tickets">🚨 Emergency ticket to doctor</button></div></div>`}
function visibleTickets(){let u=me();if(["superadmin","admin","manager","partner"].includes(u.role))return DB.tickets;if(u.role==="doctor")return DB.tickets.filter(t=>t.doctorId===u.doctorId||t.fromUser===u.username);return DB.tickets.filter(t=>t.fromUser===u.username)}
function vTickets(){let u=me(),list=visibleTickets();
return `<div class="grid g2"><div class="card"><h3>Create ticket · টিকিট তৈরি করুন</h3><label>Type</label><select id="tkType"><option>Emergency</option><option>Complaint</option><option>Follow-up</option><option>General</option></select><br>
<label>Doctor (if needed)</label><select id="tkDoctor"><option value="">Management / Committee</option>${doctorOpts()}</select><br>
<label>Subject</label><input id="tkSubject"><br><label>Details</label><textarea id="tkBody"></textarea><br><button data-action="saveTicket">Submit ticket</button>
<p class="muted">Complaint ticket Admin, Partner/Shareholder, Manager ও Management dashboard-এ দেখাবে।</p></div>
<div class="card"><h3>Tickets (${list.length})</h3>${list.slice().reverse().map(t=>`<p><b>${esc(t.subject)}</b> <span class="badge ${t.type==="Emergency"?"red":"amber"}">${esc(t.type)}</span> <span class="badge">${esc(t.status)}</span><br>
<span class="muted">${esc(t.fromName)} · ${esc(t.date)} · Doctor: ${esc(dname(t.doctorId))}</span><br>${esc(t.body)}${t.reply?`<br><b>Reply:</b> ${esc(t.reply)}`:""}
${["superadmin","admin","manager","doctor"].includes(u.role)&&t.status==="open"?`<br><input id="rep_${esc(t.id)}" placeholder="Reply / solution" style="margin:7px 0"><button class="small" data-action="replyTicket" data-id="${esc(t.id)}">Reply & close</button>`:""}</p><hr style="border:0;border-top:1px solid var(--line);margin:9px 0">`).join("")||'<p class="muted">No ticket</p>'}</div></div>`}
function saveTicket(){let u=me();DB.tickets.push({id:uid(),date:today(),fromUser:u.username,fromName:u.name,patientId:u.patientId||"",doctorId:$("tkDoctor").value,type:$("tkType").value,subject:$("tkSubject").value,body:$("tkBody").value,status:"open",reply:""});save();render()}
function replyTicket(id){let t=DB.tickets.find(x=>x.id===id);t.reply=$("rep_"+id).value;t.status="closed";save();render()}
function vAdmin(){return `${subBanner()}<div class="grid g2"><div class="card"><h3>User management · ব্যবহারকারী ব্যবস্থাপনা</h3>
<div class="grid g2"><div><label>Name</label><input id="auName"></div><div><label>User ID</label><input id="auUser"></div><div><label>Email (for password reset)</label><input id="auEmail" type="email"></div><div><label>Password</label><input id="auPass" type="password" autocomplete="new-password"></div>
<div><label>Role</label><select id="auRole"><option>doctor</option><option>nurse</option><option>reception</option><option>lab</option><option>partner</option><option>patient</option><option>manager</option><option>admin</option></select></div></div><br>
<button data-action="addUser">Create user</button><br><br><div class="twrap"><table><tr><th>User</th><th>Role</th><th>Status</th><th>Action</th></tr>
${DB.users.map(u=>`<tr><td><b>${esc(u.name)}</b><br><span class="muted">@${esc(u.username)}${u.email?" · "+esc(u.email):""}</span></td><td><select data-change="changeRole" data-id="${esc(u.id)}">${["admin","doctor","nurse","reception","lab","partner","patient","manager"].map(r=>`<option ${r===u.role?"selected":""}>${r}</option>`).join("")}</select></td>
<td><span class="badge ${u.status!=="active"?"red":""}">${esc(u.status)}</span></td><td><button class="small warn" data-action="toggleUser" data-id="${esc(u.id)}">${u.status==="active"?"Suspend":"Activate"}</button> <button class="small alt" data-action="adminResetUser" data-id="${esc(u.id)}">Reset password</button> <button class="small danger" data-action="removeUser" data-id="${esc(u.id)}">Remove</button></td></tr>`).join("")}</table></div></div>
<div class="card"><h3>Available tests at this clinic · উপলব্ধ টেস্ট নির্বাচন</h3><p class="muted">যে টেস্টের machine আছে শুধু সেটিতে tick দিন। Unticked test কোনো list-এ দেখাবে না।</p><br>
${DB.tests.map(t=>`<label style="display:flex;gap:9px;align-items:center;color:var(--ink);font-size:14px;padding:5px 0"><input type="checkbox" style="width:auto;min-height:auto" ${t.available?"checked":""} data-change="toggleTest" data-id="${esc(t.id)}"> ${esc(t.name)} - ${money(t.price)}</label>`).join("")}</div></div><br>
<div class="grid g2"><div class="card"><h3>Center settings</h3><label>Center name</label><input id="setName" value="${esc(DB.center.name)}"><br><label>Address</label><input id="setAddr" value="${esc(DB.center.address)}"><br><label>Phone</label><input id="setPhone" value="${esc(DB.center.phone)}"><br><button data-action="saveCenter">Save</button></div>
<div class="card"><h3>Backup · ব্যাকআপ</h3><p class="muted">Date-wise সব data JSON backup-এ থাকবে।</p><br><button data-action="exportBackup">Export backup JSON</button>
<br><br><label>Import backup</label><input type="file" accept=".json" data-change="importBackup"><br><button class="danger" data-action="resetDemo">Reset demo data</button></div></div>`}
function addUser(){let user=$("auUser").value.trim();if(!/^[A-Za-z0-9_.-]{3,40}$/.test(user)||DB.users.some(u=>u.username===user))return alert("Unique valid User ID required");if(($("auPass").value||"").length<6)return alert("Password min 6 characters required");
DB.users.push({id:uid(),name:$("auName").value||user,username:user,email:$("auEmail").value.trim(),pass:$("auPass").value,role:$("auRole").value,status:"active",doctorId:"d1",nurseId:"n1",partnerId:"pa1",patientId:"p1"});save();render()}
function changeRole(id,r){DB.users.find(u=>u.id===id).role=r;save();render()}
function toggleUser(id){let u=DB.users.find(x=>x.id===id);u.status=u.status==="active"?"suspended":"active";save();render()}
function removeUser(id){if(confirm("Remove this user?")){DB.users=DB.users.filter(u=>u.id!==id);save();render()}}
async function adminResetUser(id){let u=DB.users.find(x=>x.id===id);if(!u)return;
let pass=prompt("New password for @"+u.username+" (min 6 characters). Their existing sessions will be signed out.");if(pass===null)return;
if(pass.length<6)return alert("Password min 6 characters required");
try{let d=await api("api/password.php?action=admin-reset",{method:"POST",body:JSON.stringify({userId:id,password:pass})});alert(d.message||"Password reset done")}catch(e){alert(e.message)}}
function toggleTest(id,on){DB.tests.find(t=>t.id===id).available=on;save()}
function saveCenter(){DB.center.name=$("setName").value;DB.center.address=$("setAddr").value;DB.center.phone=$("setPhone").value;save();render()}
function exportBackup(){location.href="api/backup.php"}
function importBackup(input){let f=input.files[0];if(!f)return;f.text().then(async t=>{let d=JSON.parse(t);
await api("api/backup.php",{method:"POST",body:JSON.stringify({state:d})});await loadState();render();alert("Backup imported")}).catch(e=>alert("Invalid backup: "+e.message))}


/* ---- SaaS Super Admin (multi-clinic billing control) ---- */
async function loadSaas(){try{SAAS=await api("api/saas.php?action=dashboard")}catch(e){SAAS={error:e.message,clinics:[],payments:[],stats:{},due:[]}}if(view==="saas")renderMain()}
function vSaas(){if(!SAAS){loadSaas();return '<div class="card"><h3>👑 SaaS Super Admin</h3><p class="muted">Loading clinics...</p></div>'}
if(SAAS.error)return `<div class="card"><h3>👑 SaaS Super Admin</h3><p style="color:#b91c1c">${esc(SAAS.error)}</p><p class="muted">Database migration/install হয়েছে কিনা check করুন (README: SaaS migration)।</p></div>`;
let st=SAAS.stats||{},ed=(SAAS.clinics||[]).find(c=>c.id===editClinicId)||{};
return `<div class="grid g4">
<div class="card"><p class="muted">Total clinics</p><p class="big">${st.totalClinics||0}</p></div>
<div class="card"><p class="muted">Active / Paused / Expired</p><p class="big">${st.active||0} / ${st.paused||0} / ${st.expired||0}</p></div>
<div class="card"><p class="muted">SaaS income this month</p><p class="big">${money(st.monthIncome)}</p></div>
<div class="card"><p class="muted">Permanent clinics · Due soon</p><p class="big">${st.permanent||0} · ${st.dueCount||0}</p></div></div><br>
${(SAAS.due||[]).length?`<div class="notice">⚠️ <b>Due / overdue:</b> ${SAAS.due.map(c=>esc(c.name)+" ("+esc(c.computedStatus)+", due "+esc(c.paidUntil||"-")+")").join(" · ")}</div>`:""}
<div class="grid g2"><div class="card"><h3>Create clinic + Admin access · নতুন ক্লিনিক</h3>
<div class="grid g2"><div><label>Clinic name *</label><input id="scName"></div><div><label>Slug (optional)</label><input id="scSlug" placeholder="auto"></div>
<div><label>Owner</label><input id="scOwner"></div><div><label>Phone</label><input id="scPhone"></div>
<div><label>Email</label><input id="scEmail" type="email"></div><div><label>Address</label><input id="scAddress"></div>
<div><label>Plan</label><select id="scPlan"><option value="monthly">Monthly bill · মাসিক</option><option value="permanent">Permanent (one-time) · স্থায়ী</option><option value="trial">Trial 14 days</option></select></div>
<div><label>Monthly fee ৳</label><input id="scMonthly" type="number" value="3000"></div>
<div><label>One-time fee ৳ (permanent)</label><input id="scOneTime" type="number" value="50000"></div>
<div><label>Admin name</label><input id="scAdminName"></div>
<div><label>Admin User ID *</label><input id="scAdminUser"></div><div><label>Admin password *</label><input id="scAdminPass" type="password"></div></div><br>
<button data-action="saasCreate">Create clinic · ক্লিনিক তৈরি করুন</button></div>
<div class="card"><h3>Edit clinic ${ed.id?"- "+esc(ed.name):""}</h3>${ed.id?`
<div class="grid g2"><div><label>Name</label><input id="seName" value="${esc(ed.name)}"></div><div><label>Owner</label><input id="seOwner" value="${esc(ed.owner)}"></div>
<div><label>Phone</label><input id="sePhone" value="${esc(ed.phone)}"></div><div><label>Email</label><input id="seEmail" value="${esc(ed.email)}"></div>
<div><label>Plan</label><select id="sePlan">${["monthly","permanent","trial"].map(x=>`<option ${x===ed.planType?"selected":""}>${x}</option>`).join("")}</select></div>
<div><label>Monthly fee</label><input id="seMonthly" type="number" value="${ed.monthlyFee}"></div>
<div><label>One-time fee</label><input id="seOneTime" type="number" value="${ed.oneTimeFee}"></div>
<div><label>Paid until / due date</label><input id="sePaidUntil" type="date" value="${esc(ed.paidUntil||"")}"></div></div><br>
<button data-action="saasUpdate" data-id="${ed.id}">Save clinic</button>`:'<p class="muted">নিচের list থেকে Edit চাপুন।</p>'}
<hr style="margin:14px 0;border:0;border-top:1px solid var(--line)"><h3>Recent SaaS payments</h3>
${(SAAS.payments||[]).slice(0,10).map(p=>`<p><b>${esc(p.clinic_name)}</b> - ${money(p.amount)} · ${esc(p.method||"")} · ${esc(p.pay_date)}<br><span class="muted">${esc(p.period||"")} ${esc(p.note||"")}</span></p>`).join("")||'<p class="muted">No payment yet</p>'}</div></div><br>
<div class="card"><h3>All clinics · সব ক্লিনিক</h3><div class="twrap"><table><tr><th>Clinic</th><th>Plan</th><th>Status</th><th>Fee</th><th>Paid until / Due</th><th>Users</th><th>Total paid</th><th>Action</th></tr>
${(SAAS.clinics||[]).map(c=>`<tr><td><b>${esc(c.name)}</b><br><span class="muted">${esc(c.slug)} · ${esc(c.owner||"")} ${esc(c.phone||"")}</span></td>
<td>${esc(c.planType)}</td><td><span class="badge ${c.computedStatus!=="active"?"red":""}">${esc(c.computedStatus)}</span></td>
<td>${c.planType==="permanent"?money(c.oneTimeFee)+" one-time":money(c.monthlyFee)+"/month"}</td>
<td>${c.planType==="permanent"?"Permanent ∞":esc(c.paidUntil||c.nextDueDate||"-")}</td><td>${c.userCount}</td><td>${money(c.totalPaid)}</td>
<td><button class="small" data-action="saasSwitch" data-id="${c.id}">View</button>
<button class="small alt" data-action="saasPay" data-id="${c.id}">Record payment</button>
${c.planType!=="permanent"?`<button class="small navy" data-action="saasPermanent" data-id="${c.id}">Make permanent</button>`:""}
${c.computedStatus==="paused"?`<button class="small" data-action="saasActivate" data-id="${c.id}">Activate</button>`:`<button class="small warn" data-action="saasPause" data-id="${c.id}">Pause</button>`}
<button class="small alt" data-action="saasEdit" data-id="${c.id}">Edit</button>
<button class="small danger" data-action="saasDelete" data-id="${c.id}" data-slug="${esc(c.slug)}">Delete</button></td></tr>`).join("")}</table></div>
<p class="muted">Pause/expired clinic-এর সব user login-এ blocked হবে (Super Admin ছাড়া)। Permanent clinic কখনো expire হবে না।</p></div>`}
async function saasPost(action,body){let d=await api("api/saas.php?action="+action,{method:"POST",body:JSON.stringify(body)});await loadSaas();return d}
async function saasCreate(){try{await saasPost("create",{name:$("scName").value.trim(),slug:$("scSlug").value.trim(),owner:$("scOwner").value,phone:$("scPhone").value,email:$("scEmail").value,address:$("scAddress").value,planType:$("scPlan").value,monthlyFee:Number($("scMonthly").value||0),oneTimeFee:Number($("scOneTime").value||0),adminName:$("scAdminName").value,adminUsername:$("scAdminUser").value.trim(),adminPassword:$("scAdminPass").value});render();alert("Clinic created. Admin ID দিয়ে clinic login করতে পারবে।")}catch(e){alert(e.message)}}
async function saasUpdate(id){try{await saasPost("update",{id:Number(id),name:$("seName").value,owner:$("seOwner").value,phone:$("sePhone").value,email:$("seEmail").value,planType:$("sePlan").value,monthlyFee:Number($("seMonthly").value||0),oneTimeFee:Number($("seOneTime").value||0),paidUntil:$("sePaidUntil").value});editClinicId=null;render()}catch(e){alert(e.message)}}
async function saasPay(id,permanent){let c=(SAAS.clinics||[]).find(x=>x.id==id)||{};let def=permanent||c.planType==="permanent"?c.oneTimeFee:c.monthlyFee;
let amt=prompt((permanent?"Permanent one-time payment":"Monthly payment")+" amount for "+c.name,def);if(amt===null)return;
let method=prompt("Method (Cash/bKash/Nagad/Bank)","Cash");if(method===null)return;
try{await saasPost("pay",{id:Number(id),amount:Number(amt||0),method:method,permanent:!!permanent});render();alert(permanent?"Permanent access active.":"Payment recorded, paid-until 1 month extended, clinic active.")}catch(e){alert(e.message)}}
async function saasSwitch(id){try{await saasPost("switch",{id:Number(id)});await loadState();view="dashboard";render()}catch(e){alert(e.message)}}
async function saasToggle(action,id){try{await saasPost(action,{id:Number(id)});render()}catch(e){alert(e.message)}}
async function saasDelete(id,slug){let conf=prompt("Delete clinic and ALL its data? Type slug to confirm: "+slug);if(conf===null)return;
try{await saasPost("delete",{id:Number(id),confirmSlug:conf});render()}catch(e){alert(e.message)}}

/* ---- Event delegation (no inline handlers: CSP-safe, XSS-safe) ---- */
const ACTIONS={go:el=>go(el.dataset.arg),logout:()=>logout(),doLogin:()=>doLogin(),signup:()=>signup(),
social:el=>social(el.dataset.arg),showForgot:(el,e)=>showForgot(e),backToLogin:(el,e)=>backToLogin(e),requestReset:()=>requestReset(),doReset:()=>doReset(),adminResetUser:el=>adminResetUser(el.dataset.id),fillLogin:el=>fillLogin(el.dataset.user,el.dataset.pass),
createToken:()=>createToken(),saveVisit:()=>saveVisit(),saveNurse:()=>saveNurse(),saveReport:()=>saveReport(),
saveBill:()=>saveBill(),saveExpense:()=>saveExpense(),saveTicket:()=>saveTicket(),addUser:()=>addUser(),
saveCenter:()=>saveCenter(),exportBackup:()=>exportBackup(),
resetDemo:()=>alert("Demo reset is disabled in database version. Use Admin backup import, or re-run install.php on an empty database."),
setHardcopy:el=>setHardcopy(el.dataset.id,el.dataset.arg),printToken:el=>printToken(el.dataset.id),
printReport:el=>printReport(el.dataset.id),printBill:el=>printBill(el.dataset.id),
replyTicket:el=>replyTicket(el.dataset.id),saasCreate:()=>saasCreate(),saasUpdate:el=>saasUpdate(el.dataset.id),
saasPay:el=>saasPay(el.dataset.id,false),saasPermanent:el=>saasPay(el.dataset.id,true),saasSwitch:el=>saasSwitch(el.dataset.id),
saasPause:el=>saasToggle("pause",el.dataset.id),saasActivate:el=>saasToggle("activate",el.dataset.id),
saasEdit:el=>{editClinicId=Number(el.dataset.id);render()},saasDelete:el=>saasDelete(el.dataset.id,el.dataset.slug),toggleUser:el=>toggleUser(el.dataset.id),removeUser:el=>removeUser(el.dataset.id)};
document.addEventListener("click",e=>{touchSession();let t=e.target;if(t&&t.nodeType===3)t=t.parentElement;let el=t&&t.closest?t.closest("[data-action]"):null;if(el&&ACTIONS[el.dataset.action])ACTIONS[el.dataset.action](el,e)});
document.addEventListener("change",e=>{touchSession();let el=e.target.closest("[data-change]");if(!el)return;
 if(el.dataset.change==="filterDate"){filterDate=el.value;render()}
 else if(el.dataset.change==="changeRole")changeRole(el.dataset.id,el.value);
 else if(el.dataset.change==="toggleTest")toggleTest(el.dataset.id,el.checked);
 else if(el.dataset.change==="importBackup")importBackup(el)});
document.addEventListener("input",e=>{let el=e.target.closest("[data-input]");if(el&&el.dataset.input==="query"){query=el.value;renderMain()}});
setInterval(()=>{if(session&&sessionExpired()&&!loggingOut){logout().then(()=>alert("Session timeout · আবার login করুন"))}},60000);
async function loadState(){let d=await api("api/state.php");DB=d.state;currentUser=d.user;session=d.user.username}
(async function init(){resetToken=new URLSearchParams(location.search).get("reset")||"";if(resetToken){authMode="reset";try{await newCaptcha()}catch(e){apiError=e.message}renderLogin();return}try{let d=await api("api/auth.php?action=me");
 if(d.user){currentUser=d.user;session=d.user.username;touchSession();await loadState();
  view=(PERM[currentUser.role]||["dashboard"])[0];render();return}}catch(e){apiError=e.message}
 try{let cd=await api("api/saas.php?action=clinics");publicClinics=cd.clinics||[]}catch(e){}
 await newCaptcha();render()})();
