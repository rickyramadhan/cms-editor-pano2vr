import fs from 'node:fs';
import assert from 'node:assert';

const target = process.argv[2] || 'C:/xampp/htdocs/badung/bali-swing/pano2vr_player.js';
let s = fs.readFileSync(target, 'utf8');

if (s.includes('__p2vrVram2')) {
  console.log('ALREADY_PATCHED:', target);
  process.exit(0);
}

// 1. Raise in-node tile cache limit Gr (50 -> 180) and concurrent tile downloads Dn (5 -> 8)
const origInit = 'this.Dn=5;this.pe=0;this.Gr=50;';
assert(s.includes(origInit), 'Missing Gr/Dn init signature');
s = s.replace(origInit, 'this.Dn=8;this.pe=0;this.Gr=180;');

// 2. Patch ck(a,b,e): check persistent WebGL VRAM LRU pool before creating Image (0 ms revisit like 3DVista)
const origCk = 'ck(a,b,e){let f=this.D,h=this.o;f.Xt++;a.M=new Image;a.Wm++;a.Ve=1<<a.Wm;a.M.onload=this.Sv(a);a.M.onerror=this.Hr(a);a.M.onabort=this.Hr(a);a.M.crossOrigin=h.crossOrigin;a.M.setAttribute("src",e);b.cache&&h.md.push(a.M);f.Xi++}';
assert(s.includes(origCk), 'Missing ck() signature');
const newCk = 'ck(a,b,e){let f=this.D,h=this.o,g=h.O;a._u=e;if(g&&g.__p2vrVram2){let c=g.__p2vrVram2.get(e);if(c){g.__p2vrVram2.delete(e);g.__p2vrVram2.set(e,c);a.Eb=c;a.loaded=!0;a.Wm=0;a.Ve=0;h.Ma=!0;h.Eh=!0;h.update(2);return}}f.Xt++;a.M=new Image;a.Wm++;a.Ve=1<<a.Wm;a.M.onload=this.Sv(a);a.M.onerror=this.Hr(a);a.M.onabort=this.Hr(a);a.M.crossOrigin=h.crossOrigin;a.M.setAttribute("src",e);b.cache&&h.md.push(a.M);f.Xi++}';
s = s.replace(origCk, newCk);

// 3. Patch Js(a): remove useless 512x512 2D canvas drawImage copy + store uploaded WebGLTexture in LRU VRAM pool (420 desktop / 180 mobile)
const origJs = 'Js(a){function b(){a.Eb=f.createTexture();e.o.de++;f.pixelStorei(f.UNPACK_FLIP_Y_WEBGL,1);f.bindTexture(f.TEXTURE_2D,a.Eb);try{f.texImage2D(f.TEXTURE_2D,0,f.RGBA,f.RGBA,f.UNSIGNED_BYTE,a.M)}catch(h){f.texImage2D(f.TEXTURE_2D,0,f.RGBA,1,1,0,f.RGBA,f.UNSIGNED_BYTE,new Uint8Array([128,128,128,250]))}}let e=\r\nthis;e.o.Ma=!0;e.o.Eh=!0;a.loaded=!0;a.Wm=0;a.Ve=0;let f=e.o.O;this.Eo();null!=a.M&&a.M.complete&&("decode"in a.M?a.M.decode().then(()=>{a.M&&(a.vb=document.createElement("canvas"),a.vb.width=a.M.width,a.vb.height=a.M.height,a.Yd=a.vb.getContext("2d"),a.Yd&&a.Yd.drawImage(a.M,0,0),b(),a.Yd&&(delete a.Yd,a.Yd=null))}):b());e.o.update(2)}';
const origJsLF = origJs.replace(/\r\n/g, '\n');
const jsTarget = s.includes(origJs) ? origJs : (s.includes(origJsLF) ? origJsLF : null);
assert(jsTarget, 'Missing Js() signature');
const newJs = 'Js(a){function b(){if(!f)return;let m=f.__p2vrVram2||(f.__p2vrVram2=new Map),lim=window.innerWidth<800?180:420;if(a._u&&m.has(a._u)){a.Eb=m.get(a._u);m.delete(a._u);m.set(a._u,a.Eb);return}a.Eb=f.createTexture();e.o.de++;f.pixelStorei(f.UNPACK_FLIP_Y_WEBGL,1);f.bindTexture(f.TEXTURE_2D,a.Eb);try{f.texImage2D(f.TEXTURE_2D,0,f.RGBA,f.RGBA,f.UNSIGNED_BYTE,a.M)}catch(h){f.texImage2D(f.TEXTURE_2D,0,f.RGBA,1,1,0,f.RGBA,f.UNSIGNED_BYTE,new Uint8Array([128,128,128,250]))}if(a._u){m.set(a._u,a.Eb);while(m.size>lim){let k=m.keys().next().value,t=m.get(k);m.delete(k);try{f.deleteTexture(t);e.o.de--}catch(h){}}}a.M=null}let e=this;e.o.Ma=!0;e.o.Eh=!0;a.loaded=!0;a.Wm=0;a.Ve=0;let f=e.o.O;this.Eo();null!=a.M&&a.M.complete&&("decode"in a.M?a.M.decode().then(()=>{a.M&&b();e.o.update(2)}):b());e.o.update(2)}';
s = s.replace(jsTarget, newJs);

// 4. Patch Ks(): upload max 1 tile/frame while panning (zero 144Hz frame hitch), 3 tiles/frame when idle
const origKs = 'Ks(){let a=2;for(;0<this.Jl.length&&0<a;){let b=this.Jl.shift();this.Js(b);a--}}';
assert(s.includes(origKs), 'Missing Ks() signature');
const newKs = 'Ks(){let a=document.body&&document.body.classList.contains("smt-panning")?1:3;for(;0<this.Jl.length&&0<a;){let b=this.Jl.shift();this.Js(b);a--}}';
s = s.replace(origKs, newKs);

// 5. Patch $m(): do not deleteTexture() for tiles managed by __p2vrVram2 LRU pool
const origEvict = 'e.Eb&&(f.deleteTexture(e.Eb),a.de--,e.Eb=0)';
assert(s.includes(origEvict), 'Missing $m() eviction signature');
const newEvict = 'e.Eb&&(!(f.__p2vrVram2&&e._u&&f.__p2vrVram2.has(e._u))&&(f.deleteTexture(e.Eb),a.de--),e.Eb=0)';
s = s.replace(origEvict, newEvict);

// 6. Patch pi(): stop reading ia.offsetWidth/offsetHeight 144x/sec (forced layout reflow every frame!) -> check every 20 frames
const origPiResize = 'this.H.width!=this.ia.offsetWidth||this.H.height!=this.ia.offsetHeight)&&(this.H.width=this.ia.offsetWidth,this.H.height=this.ia.offsetHeight)';
assert(s.includes(origPiResize), 'Missing pi() resize check signature');
const newPiResize = '0===this.Tl%20&&(this.H.width!=this.ia.offsetWidth||this.H.height!=this.ia.offsetHeight))&&(this.H.width=this.ia.offsetWidth,this.H.height=this.ia.offsetHeight)';
s = s.replace(origPiResize, newPiResize);

// 7. Patch Qu(): 144Hz delta-time normalized drag smoothing, zoom smoothing, and 3DVista-style silky inertia!
const origQu = 'Qu(){var a=this.D;let b=this.qa;this.U.Sj()&&(this.K.pc?(b.ma.x=.4*(this.oa.na.x-b.na.x),b.ma.y=.4*(this.oa.na.y-b.na.y),b.na.x+=b.ma.x,b.na.y+=b.ma.y):(b.ma.x=.1*-this.oa.ma.x*this.K.sensitivity/8,b.ma.y=\r\n.1*-this.oa.ma.y*this.K.sensitivity/8),this.Zr(b.ma.x,b.ma.y),this.update());b.fov.active&&(this.K.re&&b.fov.center.enabled?this.no(.4*(b.fov.nc-a.fov.m),b.fov.center):this.vh(.4*(b.fov.nc-a.fov.m)),.001>Math.abs(b.fov.nc-a.fov.m)/a.fov.m&&(b.fov.active=!1),this.update());!b.enabled||0==b.ma.x&&0==b.ma.y||this.U.Sj()||(a=.9*(1-b.cn),b.ma.x*=a,b.ma.y*=a,this.I.Nj=!0,.01>b.ma.x*b.ma.x+b.ma.y*b.ma.y?(b.ma.x=0,b.ma.y=0):(this.Zr(b.ma.x,b.ma.y),this.update()))}';
const origQuLF = origQu.replace(/\r\n/g, '\n');
const quTarget = s.includes(origQu) ? origQu : (s.includes(origQuLF) ? origQuLF : null);
assert(quTarget, 'Missing Qu() signature');
const newQu = 'Qu(){var a=this.D;let b=this.qa,n=performance.now(),dt=this._qT?Math.min(33,Math.max(1,n-this._qT))/16.6667:1;this._qT=n;let kd=1-Math.pow(.32,dt),kz=1-Math.pow(.58,dt);this.U.Sj()&&(this.K.pc?(b.ma.x=kd*(this.oa.na.x-b.na.x),b.ma.y=kd*(this.oa.na.y-b.na.y),b.na.x+=b.ma.x,b.na.y+=b.ma.y):(b.ma.x=.1*-this.oa.ma.x*this.K.sensitivity/8*dt,b.ma.y=.1*-this.oa.ma.y*this.K.sensitivity/8*dt),this.Zr(b.ma.x,b.ma.y),this.update());b.fov.active&&(this.K.re&&b.fov.center.enabled?this.no(kz*(b.fov.nc-a.fov.m),b.fov.center):this.vh(kz*(b.fov.nc-a.fov.m)),.001>Math.abs(b.fov.nc-a.fov.m)/a.fov.m&&(b.fov.active=!1),this.update());!b.enabled||0==b.ma.x&&0==b.ma.y||this.U.Sj()||(a=Math.pow(.93*(1-b.cn),dt),b.ma.x*=a,b.ma.y*=a,this.I.Nj=!0,.003>b.ma.x*b.ma.x+b.ma.y*b.ma.y?(b.ma.x=0,b.ma.y=0):(this.Zr(b.ma.x,b.ma.y),this.update()))}';
s = s.replace(quTarget, newQu);

fs.writeFileSync(target, s, 'utf8');
console.log('PATCHED_3DVISTA_ENGINE_OK:', target);
