// Tiny cel-shaded WebGL figure renderer + original character models for Lantern Keeper.
// No libraries. window.M3 = {has, snap, live, draw, voxel, ok}
(function(){
'use strict';
const PI=Math.PI,sin=Math.sin,cos=Math.cos;
// ---------- matrices (column-major) ----------
function mul(a,b){const o=new Float32Array(16);for(let c=0;c<4;c++)for(let r=0;r<4;r++)o[c*4+r]=a[r]*b[c*4]+a[4+r]*b[c*4+1]+a[8+r]*b[c*4+2]+a[12+r]*b[c*4+3];return o;}
const ID=()=>new Float32Array([1,0,0,0,0,1,0,0,0,0,1,0,0,0,0,1]);
const T=(x,y,z)=>new Float32Array([1,0,0,0,0,1,0,0,0,0,1,0,x,y,z,1]);
const S=(x,y,z)=>new Float32Array([x,0,0,0,0,y,0,0,0,0,z,0,0,0,0,1]);
const RX=a=>new Float32Array([1,0,0,0,0,cos(a),sin(a),0,0,-sin(a),cos(a),0,0,0,0,1]);
const RY=a=>new Float32Array([cos(a),0,-sin(a),0,0,1,0,0,sin(a),0,cos(a),0,0,0,0,1]);
const RZ=a=>new Float32Array([cos(a),sin(a),0,0,-sin(a),cos(a),0,0,0,0,1,0,0,0,0,1]);
const rot=(x,y,z)=>{let m=ID();if(y)m=mul(m,RY(y));if(x)m=mul(m,RX(x));if(z)m=mul(m,RZ(z));return m;};
function persp(f,asp,n,fr){const t=1/Math.tan(f/2),d=1/(n-fr);return new Float32Array([t/asp,0,0,0,0,t,0,0,0,0,(fr+n)*d,-1,0,0,2*fr*n*d,0]);}
const hexC={};
function hex(h){if(hexC[h])return hexC[h];let s=h.slice(1);if(s.length===3)s=[...s].map(c=>c+c).join('');const n=parseInt(s.slice(0,6),16);return hexC[h]=[(n>>16&255)/255,(n>>8&255)/255,(n&255)/255];}
// ---------- primitive meshes, unit sized and centred ----------
function surf(P,nu,nv){const v=[],e=1e-3,at=(a,b)=>{const p=P(a,b),q=P(a+e,b),r=P(a,b+e),x=[q[0]-p[0],q[1]-p[1],q[2]-p[2]],y=[r[0]-p[0],r[1]-p[1],r[2]-p[2]];
    let n=[y[1]*x[2]-y[2]*x[1],y[2]*x[0]-y[0]*x[2],y[0]*x[1]-y[1]*x[0]],l=Math.hypot(...n);if(l<1e-9){n=[p[0],p[1]||.001,p[2]];l=Math.hypot(...n)||1;}return [p,n.map(k=>k/l)];};
  const g=[];for(let j=0;j<=nv;j++)for(let i=0;i<=nu;i++)g.push(at(i/nu,Math.min(.9985,Math.max(.0005,j/nv))));
  for(let j=0;j<nv;j++)for(let i=0;i<nu;i++){const a=j*(nu+1)+i;for(const k of [a,a+nu+1,a+nu+2,a,a+nu+2,a+1])v.push(...g[k][0],...g[k][1]);}return v;}
const lerp=(a,b,t)=>a+(b-a)*t;
const prof=(pts,t)=>{for(let i=1;i<pts.length;i++)if(t<=pts[i][0]){const a=pts[i-1],b=pts[i],k=(t-a[0])/(b[0]-a[0]),s=k*k*(3-2*k);return lerp(a[1],b[1],s);}return pts[pts.length-1][1];};
const rev=(rf,off)=>(u,t)=>{const a=u*2*PI,r=rf(t,a)/2,o=off?off(t):[0,0];return [sin(a)*r+o[0],.5-t,cos(a)*r+o[1]];};
function meshes(){
  const M={},rd=(t,k)=>t<k?Math.sqrt(Math.max(0,1-Math.pow((k-t)/k,2))):t>1-k?Math.sqrt(Math.max(0,1-Math.pow((t-1+k)/k,2))):1;
  const ball=(f)=>surf((u,t)=>{const a=u*2*PI,b=t*PI;return f(sin(b)*sin(a)/2,cos(b)/2,sin(b)*cos(a)/2);},28,18);
  M.sph=ball((x,y,z)=>[x,y,z]);
  // anime head: round skull, slim jaw
  M.head=ball((x,y,z)=>{const k=y<0?Math.pow(-y*2,1.5):0;return [x*(1-.36*k),y,z*(1-.2*k)+(y<0&&z>0?.02*k:0)];});
  {const v=[],F=[[[0,0,1],[1,0,0],[0,1,0]],[[0,0,-1],[-1,0,0],[0,1,0]],[[1,0,0],[0,0,-1],[0,1,0]],[[-1,0,0],[0,0,1],[0,1,0]],[[0,1,0],[1,0,0],[0,0,-1]],[[0,-1,0],[1,0,0],[0,0,1]]];for(const [n,u,w] of F)for(const [a,b] of [[-1,-1],[1,-1],[1,1],[-1,-1],[1,1],[-1,1]])v.push(...[0,1,2].map(i=>(n[i]+u[i]*a+w[i]*b)/2),...n);M.cube=v;}
  const se=(v,p)=>Math.sign(v)*Math.pow(Math.abs(v),p);
  M.box=surf((u,t)=>{const a=u*2*PI,b=t*PI,p=.24,c=se(sin(b),p);return [c*se(sin(a),p)/2,se(cos(b),p)/2,c*se(cos(a),p)/2];},32,16);
  M.cyl=surf(rev(t=>rd(t,.03)),24,14);M.cone=surf(rev(t=>Math.max(.001,t)*rd(Math.max(.5,t),.03)),20,10);
  M.tap=surf(rev(t=>lerp(.68,1,t)*rd(t,.03)),24,12);M.pat=surf(rev(t=>lerp(1,.68,t)*rd(t,.05)),24,12);
  M.limb=surf(rev(t=>lerp(1,.7,t)*rd(t,.16)),20,14);
  M.bust=surf(rev(t=>prof([[0,.3],[.07,.78],[.2,1],[.42,.96],[.72,.7],[1,.86]],t)*rd(Math.max(t,.1),.02)),28,18);
  M.bustm=surf(rev(t=>prof([[0,.3],[.06,.82],[.17,1.06],[.4,1.02],[.75,.8],[1,.82]],t)*rd(Math.max(t,.1),.02)),28,18);
  M.headm=ball((x,y,z)=>{const k=y<0?Math.pow(-y*2,1.9):0;return [x*(1-.27*k),y*1.02,z*(1-.16*k)+(y<0&&z>0?.03*k:0)];});
  M.bell=surf(rev((t,a)=>lerp(.5,1,Math.pow(t,.85))*(1+.07*t*t*cos(a*9))*rd(Math.max(t,.5),.012)),54,14);
  M.boot=surf((u,t)=>{const a=u*2*PI,b=t*PI,x=sin(b)*sin(a)/2,y=cos(b)/2,z=sin(b)*cos(a)/2;return [x*(1+.15*z),Math.max(y,-.34)+(z>0?-.18*z:0),z];},22,14);
  // tapered curved strand of hair / horn / ribbon
  M.lock=surf(rev(t=>Math.pow(1-t,.62)*prof([[0,.45],[.22,1],[1,1]],t),t=>[.42*t*t,0]),14,14);
  M.cape=surf((u,t)=>{const a=PI+(u-.5)*3.3,r=lerp(.42,1,Math.pow(t,.8))*(1+.08*t*cos(u*34))/2;return [sin(a)*r,.5-t-.03*t*cos(u*22),cos(a)*r+.12];},40,12);
  M.wing=surf((u,t)=>{const k=1-t,w=Math.sin(Math.min(1,k*1.15)*PI*.5)*(.5-.12*Math.abs(((k*5)%1)-.5));return [(u<.5?u*2-.5:1.5-u*2)*2*w*.5,t-.5+(k*k*.0),(u<.5?.5:-.5)*.08*k];},20,22);
  M.ring=surf((u,v)=>{const a=u*2*PI,b=-v*2*PI,r=.018;return [sin(a)*(.48+cos(b)*r),sin(b)*r,cos(a)*(.48+cos(b)*r)];},56,8);
  {const v=[],push=(p,n)=>v.push(p[0],p[1],p[2],n[0],n[1],n[2]),a=[-.5,-.5],b=[.5,-.5],c=[0,.5],z=.5,tri=(p,q,r,n)=>[p,q,r].forEach(k=>push(k,n));
    tri([...a,z],[...b,z],[...c,z],[0,0,1]);tri([...b,-z],[...a,-z],[...c,-z],[0,0,-1]);
    for(const [p,q] of [[a,b],[b,c],[c,a]]){const dx=q[0]-p[0],dy=q[1]-p[1],l=Math.hypot(dx,dy),n=[dy/l,-dx/l,0];tri([...p,-z],[...q,-z],[...q,z],n);tri([...p,-z],[...q,z],[...p,z],n);}M.tri=v;}
  // crescent scythe blade lying in the xy plane, tip pointing right-down
  M.blade=surf((u,t)=>{const a=lerp(1.75,.1,t),w=Math.pow(1-t,.6)*.2+.004,s=u*2*PI,R=.62+cos(s)*w*.5-w*.2;return [cos(a)*R-.12,sin(a)*R*.8-.3,-sin(s)*w*.12];},14,26);
  return M;}
// ---------- renderer ----------
const VS='attribute vec3 p,n;uniform mat4 uVP,uM,uR;uniform vec3 uS;uniform float uO;varying vec3 vN,vP;varying float vY;void main(){vec3 q=p;if(uO>0.)q*=(uS+vec3(uO*2.))/uS;vec4 w=uM*vec4(q,1.);vN=mat3(uR)*(n/uS);vP=p;vY=w.y;gl_Position=uVP*w;}';
const FS=`precision highp float;varying vec3 vN,vP;varying float vY;uniform vec3 uC,uL,uRim,uV;uniform float uE,uO,uF,uK;uniform vec4 uH;uniform sampler2D uT;
void main(){vec3 col=uC;float edge=0.;
 if(uK>1.5&&uK<2.5){ // hair shell: cut the face opening with a jagged fringe
  float ax=abs(vP.x),x=vP.x+uH.w;float saw=abs(fract(x*uH.z)*2.-1.);float ln=uH.x+uH.y*(pow(saw,.8)-.5)-smoothstep(.27,.4,ax)*.34;
  if(vP.z>-.06&&vP.y<ln)discard;if(vP.y<-.3)discard;edge=(vP.z>-.02)?1.-smoothstep(.0,.05,vP.y-ln):0.;}
 if(uO>0.){vec3 oc=uC*uC*.32+vec3(.035,.02,.06);gl_FragColor=vec4(mix(oc,vec3(1.),uF),1.);return;}
 vec3 N=normalize(vN);if(!gl_FrontFacing)N=-N;float d=dot(N,uL);
 if(uK>.5&&uK<1.5){d=d*.45+.42;if(vP.z>.0){vec4 t=texture2D(uT,vec2(vP.x+.5,.5-vP.y));col=mix(col,t.rgb/max(t.a,.001),t.a);}}
 float s1=smoothstep(.16,.24,d),s2=smoothstep(-.38,-.28,d);
 vec3 sh=col*mix(vec3(.62,.52,.78),vec3(.80,.70,.86),s2);vec3 c=mix(sh,col,s1);
 c*=mix(.9,1.06,clamp(vY*.45,0.,1.));
 if(uK>1.5){float b=vP.y-.2+.03*sin(vP.x*34.);c=mix(c,c*1.25+.12,(1.-smoothstep(.015,.05,abs(b)))*s1*.8);c=mix(c,c*.72,edge*.7);}
 else if(uK<.5){float sp=pow(max(dot(N,normalize(uL+uV)),0.),40.);c+=smoothstep(.55,.7,sp)*.13;}
 float r=pow(1.-max(dot(N,uV),0.),2.6);c+=uRim*smoothstep(.5,.72,r)*smoothstep(-.5,.4,N.y+.2)*.42;
 c=mix(c,uC*1.05+pow(max(dot(N,uV),0.),2.)*.35,uE);c=mix(c,vec3(1.),uF);gl_FragColor=vec4(c,1.);}`;
function Renderer(size){
  const cv=document.createElement('canvas');cv.width=cv.height=size;
  const gl=cv.getContext('webgl',{alpha:true,antialias:true,premultipliedAlpha:true,preserveDrawingBuffer:true});if(!gl)return null;
  const sh=(t,s)=>{const x=gl.createShader(t);gl.shaderSource(x,s);gl.compileShader(x);if(!gl.getShaderParameter(x,gl.COMPILE_STATUS))throw new Error(gl.getShaderInfoLog(x));return x;};
  const pr=gl.createProgram();gl.attachShader(pr,sh(gl.VERTEX_SHADER,VS));gl.attachShader(pr,sh(gl.FRAGMENT_SHADER,FS));gl.linkProgram(pr);if(!gl.getProgramParameter(pr,gl.LINK_STATUS))throw new Error(gl.getProgramInfoLog(pr)||'link');gl.useProgram(pr);
  const U={};['uVP','uM','uR','uS','uO','uC','uL','uRim','uV','uE','uF','uK','uH','uT'].forEach(k=>U[k]=gl.getUniformLocation(pr,k));
  const ap=gl.getAttribLocation(pr,'p'),an=gl.getAttribLocation(pr,'n'),B={},src=meshes();
  for(const k in src){const b=gl.createBuffer();gl.bindBuffer(gl.ARRAY_BUFFER,b);gl.bufferData(gl.ARRAY_BUFFER,new Float32Array(src[k]),gl.STATIC_DRAW);B[k]={b,n:src[k].length/6};}
  gl.enableVertexAttribArray(ap);gl.enableVertexAttribArray(an);gl.enable(gl.DEPTH_TEST);gl.enable(gl.CULL_FACE);gl.enable(gl.BLEND);gl.blendFunc(gl.ONE,gl.ONE_MINUS_SRC_ALPHA);
  let cur='';const tx={};
  const texOf=(m)=>{if(!m.face)return null;if(tx[m.id])return tx[m.id];const t=gl.createTexture();gl.bindTexture(gl.TEXTURE_2D,t);gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL,true);gl.texImage2D(gl.TEXTURE_2D,0,gl.RGBA,gl.RGBA,gl.UNSIGNED_BYTE,paintFace(m.face));gl.generateMipmap(gl.TEXTURE_2D);gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_MIN_FILTER,gl.LINEAR_MIPMAP_LINEAR);gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_S,gl.CLAMP_TO_EDGE);gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_T,gl.CLAMP_TO_EDGE);return tx[m.id]=t;};
  return {cv,lost:()=>gl.isContextLost(),draw(model,pose,cam,o={}){
    if(gl.isContextLost())return false;
    gl.viewport(0,0,size,size);gl.clearColor(0,0,0,0);gl.clear(gl.COLOR_BUFFER_BIT|gl.DEPTH_BUFFER_BIT);cur='';
    const yaw=cam.yaw||0,pit=cam.pitch||0,vp=mul(persp(cam.fov||.62,1,.05,40),mul(T(0,0,-cam.dist),mul(RX(pit),mul(RY(-yaw),T(-(cam.tx||0),-cam.ty,0)))));
    const V=[sin(yaw)*cos(pit),sin(pit),cos(yaw)*cos(pit)],lx=o.light||[-.45,.7,.55],ll=Math.hypot(...lx);
    // light follows the camera so faces are always readable
    const L=[(lx[0]*cos(yaw)+lx[2]*sin(yaw))/ll,lx[1]/ll,(-lx[0]*sin(yaw)+lx[2]*cos(yaw))/ll];
    gl.uniformMatrix4fv(U.uVP,false,vp);gl.uniform3fv(U.uL,L);gl.uniform3fv(U.uV,V);gl.uniform3fv(U.uRim,hex(o.rim||model.rim||'#8a7aff'));gl.uniform1f(U.uF,o.flash||0);
    const bones=skeleton(model,pose||{});{const t=texOf(model);if(t)gl.bindTexture(gl.TEXTURE_2D,t);}
    for(let pass=0;pass<2;pass++){const ol=pass===0;gl.cullFace(ol?gl.FRONT:gl.BACK);
      for(const q of model.parts){const [m,bn,x,y,z,sx,sy,sz,c,rx,ry,rz,e]=q;if(ol&&(m==='ring'||m==='cape'||m==='wing'||e===1||e===2))continue;const k=e==='face'?1:e==='hair'?2:e==='lock'?3:0,open=m==='cape'||m==='wing'||k===2;if(open&&!ol)gl.disable(gl.CULL_FACE);else gl.enable(gl.CULL_FACE);gl.uniform1f(U.uK,k);if(k===2)gl.uniform4fv(U.uH,q[13]||[.16,.16,3.2,0]);
        const b=bones[bn]||bones.root;let R=b.r,M=mul(b.m,T(x,y,z));if(rx||ry||rz){const rr=rot(rx||0,ry||0,rz||0);R=mul(R,rr);M=mul(M,rr);}M=mul(M,S(sx,sy,sz));
        if(cur!==m){gl.bindBuffer(gl.ARRAY_BUFFER,B[m].b);gl.vertexAttribPointer(ap,3,gl.FLOAT,false,24,0);gl.vertexAttribPointer(an,3,gl.FLOAT,false,24,12);cur=m;}
        gl.uniformMatrix4fv(U.uM,false,M);gl.uniformMatrix4fv(U.uR,false,R);gl.uniform3f(U.uS,sx,sy,sz);gl.uniform3fv(U.uC,hex(c));gl.uniform1f(U.uE,e===1||e===2?1:0);gl.uniform1f(U.uO,ol?(model.ol||.016):0);gl.drawArrays(gl.TRIANGLES,0,B[m].n);}}
    return true;}};}
// ---------- skeleton ----------
const PIV={torso:[0,.86,0,'root'],head:[0,.68,0,'torso'],armL:[-.255,.54,0,'torso'],armR:[.255,.54,0,'torso'],legL:[-.12,.86,0,'root'],legR:[.12,.86,0,'root'],cape:[0,.58,-.06,'torso'],fx:[0,0,0,'root'],pet:[0,0,0,'root'],wpn:[0,-.62,.03,'armR']};
function skeleton(model,pose){const o={},g=(k)=>pose[k]||[0,0,0];const r=pose.root||[0,0,0,0,0,0];const mr=rot(r[3]||0,r[4]||0,r[5]||0);const sc=model.scale||1;
  o.root={r:mr,m:mul(mul(T(r[0],r[1],r[2]),mr),S(sc,sc,sc))};
  for(const k of ['torso','head','armL','armR','legL','legR','cape','fx','pet','wpn']){const p=(model.piv&&model.piv[k])||PIV[k],a=g(k),q=rot(a[0],a[1],a[2]),P=o[p[3]];o[k]={r:mul(P.r,q),m:mul(mul(P.m,T(p[0]+(a[3]||0),p[1]+(a[4]||0),p[2]+(a[5]||0))),q)};}
  return o;}
const mix=(a,b,k)=>a.map((x,i)=>x+((b[i]||0)-x)*k);
const eo=k=>1-Math.pow(1-Math.min(1,Math.max(0,k)),3);
function poseOf(model,name,t,k=0){
  const w=sin(t*2.2),H=model.hold||{},b={root:[0,model.fly?.12+sin(t*2)*.05:0,0,0,0,0],torso:[w*.02,sin(t*1.1)*.04,0],head:[w*.03,sin(t*.8)*.1,0],armL:[.05+w*.05,0,-.2-w*.02],armR:[.05-w*.05,0,.2+w*.02],legL:[.04,0,-.05],legR:[-.06,0,.05],cape:[.12+w*.07,0,0],fx:[0,t*1.4,0],pet:[0,0,0,0,sin(t*2.6)*.05,0],wpn:[0,0,0]};
  for(const j in H)b[j]=mix(H[j],b[j].map((x,i)=>x+(H[j][i]||0)),1);
  if(name==='attack'){const e=k<.35?-eo(k/.35):-1+2*eo((k-.35)/.4),back=k>.75?(1-k)/.25:1,q=back;b.torso=[.1*e,-.5*e*q,0];b.armR=[(-1.7+1.5*(e>0?e:e*.9))*q,0,.2];b.armL=[.5*q,0,-.35];b.root=[0,b.root[1],.22*Math.max(0,e)*q,0,0,0];b.legR=[-.45*Math.max(0,e)*q,0,0];b.legL=[.4*Math.max(0,e)*q,0,0];}
  else if(name==='cast'){const q=Math.sin(Math.min(1,k)*PI);b.armL=[-2.3*q,0,-.35];b.armR=[-2.3*q,0,.35];b.torso=[-.16*q,0,0];b.head=[-.22*q,0,0];b.root=[0,(model.fly?.12:0)+.1*q,0,0,0,0];b.cape=[.12+.7*q,0,0];}
  else if(name==='hurt'){const q=Math.sin(Math.min(1,k)*PI);b.torso=[-.35*q,.2*q,0];b.head=[-.3*q,0,.15*q];b.armL=[-.7*q,0,-.6*q];b.armR=[-.7*q,0,.6*q];b.root=[0,b.root[1],-.12*q,0,0,0];}
  else if(name==='down'){b.root=[0,.12,0,-1.35,0,.15];b.armL=[-.4,0,-.8];b.armR=[-.2,0,.9];}
  else if(name==='cool'){b.torso=[.06,-.38,.04+w*.01];b.head=[.02,.3,-.04];b.armR=[-1.35+w*.03,0,.32];b.armL=[.35,0,-.55];b.legL=[-.18,0,-.2];b.legR=[.22,0,.2];b.cape=[.75+w*.14,0,.1];}
  else if(name==='power'){b.torso=[-.12,0,0];b.head=[-.12,0,0];b.armR=[-.5,0,1.05+w*.05];b.armL=[-.5,0,-1.05-w*.05];b.legL=[0,0,-.24];b.legR=[0,0,.24];b.root[1]+=.05;b.cape=[1+w*.16,0,0];}
  if(model.anim)model.anim(b,t,name,k);
  return b;}
// ---------- model builders ----------
const E=2; // emissive, no outline
// ---------- hand-painted anime faces (2D canvas -> texture on the head) ----------
function paintFace(f){const S=512,cv=document.createElement('canvas');cv.width=cv.height=S;const c=cv.getContext('2d');c.lineCap='round';c.lineJoin='round';
  const dark=f.lash||'#2a1a30',ir=f.iris||'#7a5ad0',ir2=f.iris2||'#d8b8ff',W=f.w||(f.male?41:46),H=f.h||(f.male?41:58),ey=f.y||288,ex=f.x||92,sharp=f.sharp||0;
  const shade=c.createLinearGradient(0,150,0,260);shade.addColorStop(0,'rgba(150,90,130,.34)');shade.addColorStop(1,'rgba(150,90,130,0)');c.fillStyle=shade;if(!f.noshade)c.fillRect(0,120,S,140);
  if(f.blush!==0)for(const s of [-1,1]){const g=c.createRadialGradient(256+s*118,ey+62,2,256+s*118,ey+62,38);g.addColorStop(0,'rgba(255,110,120,'+(f.blush||.34)+')');g.addColorStop(1,'rgba(255,110,120,0)');c.fillStyle=g;c.fillRect(256+s*118-40,ey+20,80,84);}
  for(const s of [-1,1]){c.save();c.translate(256+s*ex,ey);c.scale(s,1); // x>0 is the outer corner
    if(f.closed){c.strokeStyle=dark;c.lineWidth=9;c.beginPath();c.moveTo(-W,-4);c.quadraticCurveTo(0,26,W,-6);c.stroke();}
    else{const top=-H+sharp*14,sh=()=>{c.beginPath();c.moveTo(-W,6);c.quadraticCurveTo(-W*.7,top,0,top-2);c.quadraticCurveTo(W*.95,top+4,W+4,-10-sharp*16);c.quadraticCurveTo(W*.8,H*.72,W*.15,H*.82);c.quadraticCurveTo(-W*.75,H*.8,-W,6);};
      sh();c.fillStyle='#fffdfd';c.fill();c.save();sh();c.clip();
      const g=c.createLinearGradient(0,-H,0,H);g.addColorStop(0,'#140c1e');g.addColorStop(.38,ir);g.addColorStop(1,ir2);c.fillStyle=g;c.beginPath();c.ellipse(-3,2,W*.68,H*.86,0,0,7);c.fill();c.strokeStyle='rgba(20,10,30,.75)';c.lineWidth=5;c.stroke();
      c.fillStyle='#120a1a';c.beginPath();if(f.slit)c.ellipse(-3,2,6,H*.5,0,0,7);else c.ellipse(-3,-2,W*.28,H*.36,0,0,7);c.fill();
      c.globalAlpha=.55;c.fillStyle=ir2;c.beginPath();c.ellipse(-3,H*.48,W*.4,H*.24,0,0,7);c.fill();c.globalAlpha=1;
      c.fillStyle='rgba(60,30,80,.28)';c.fillRect(-W-6,top-4,W*2+14,18);
      c.fillStyle='#fff';c.beginPath();c.ellipse(-14*s-3,-H*.36,11,15,.3,0,7);c.fill();c.beginPath();c.ellipse(13*s-3,H*.34,6,7,0,0,7);c.fill();c.restore();
      c.strokeStyle=dark;c.lineWidth=12;c.beginPath();c.moveTo(-W,6);c.quadraticCurveTo(-W*.7,top,0,top-2);c.quadraticCurveTo(W*.95,top+4,W+4,-10-sharp*16);c.stroke();
      c.lineWidth=f.male?0.01:8;c.beginPath();c.moveTo(W+2,-10-sharp*16);c.lineTo(W+17,-22-sharp*16);c.moveTo(W-6,-26-sharp*10);c.lineTo(W+9,-40-sharp*12);c.stroke();
      c.lineWidth=3.5;c.globalAlpha=.7;c.beginPath();c.moveTo(W*.1,H*.84);c.quadraticCurveTo(W*.6,H*.78,W*.86,H*.36);c.stroke();c.globalAlpha=.5;c.beginPath();c.moveTo(-W*.6,top-12);c.quadraticCurveTo(W*.3,top-24,W*.95,top);c.stroke();c.globalAlpha=1;}
    c.strokeStyle=f.brow||dark;c.lineWidth=f.bw||(f.male?13:8);c.beginPath();const by=-H-(f.male?27:34),an=(f.angry||0)*16;c.moveTo(-W*.75,by+an);c.quadraticCurveTo(W*.2,by-14,W*1.05,by+6-an*.7);c.stroke();c.restore();}
  c.strokeStyle='rgba(150,70,70,.65)';c.lineWidth=4;c.beginPath();c.moveTo(253,ey+62);c.lineTo(259,ey+68);c.stroke();
  const my=ey+104;c.strokeStyle='#8a3038';c.lineWidth=5;c.beginPath();
  if(f.mouth==='smile'){c.moveTo(232,my-2);c.quadraticCurveTo(256,my+17,280,my-2);c.stroke();}
  else if(f.mouth==='open'){c.moveTo(234,my-4);c.quadraticCurveTo(256,my+4,278,my-4);c.quadraticCurveTo(256,my+34,234,my-4);c.fillStyle='#8a2030';c.fill();c.stroke();}
  else if(f.mouth==='smirk'){c.moveTo(236,my+3);c.quadraticCurveTo(262,my+9,282,my-8);c.stroke();}
  else if(f.mouth==='fang'){c.moveTo(228,my);c.quadraticCurveTo(256,my+11,284,my-3);c.stroke();c.fillStyle='#fff';for(const x of [240,268]){c.beginPath();c.moveTo(x-6,my+3);c.lineTo(x,my+19);c.lineTo(x+6,my+3);c.fill();}}
  else if(f.mouth!=='none'){c.moveTo(242,my);c.quadraticCurveTo(256,my+4,270,my);c.stroke();}
  if(f.extra)f.extra(c,ey);return cv;}
// ---------- figure builder ----------
const TW=PI*2;
function human(o){const P=[],a=(...q)=>P.push(q),sk=o.skin||'#ffe0cc',top=o.top,bt=o.bottom,sl=o.sleeve||top,sho=o.shoe||'#2a2030';
  for(const s of [-1,1]){const l=s<0?'legL':'legR',r=s<0?'armL':'armR';
    a('limb',l,0,-.2,0,.215,.48,.23,bt);a('limb',l,0,-.56,-.01,.165,.46,.175,o.sock||bt);a('limb',l,0,-.63,0,.2,.32,.21,sho);a('boot',l,0,-.8,.05,.17,.17,.34,sho);if(o.cuff)a('ring',l,0,-.5,0,.22,.9,.23,o.cuff,0,0,0,1);
    a('sph',r,0,-.01,0,.2,.2,.2,o.shoulder||sl);a('limb',r,0,-.16,0,.165,.36,.17,sl);a('limb',r,0,-.42,0,.14,.34,.145,o.fore||sl);a('sph',r,0,-.61,.005,.115,.15,.12,o.glove||sk);if(o.bell)a('bell',r,0,-.42,0,.34,.36,.3,o.bell);}
  a(o.male?'bustm':'bust','torso',0,.31,0,o.male?.55:.5,.66,.31,top);a('cyl','torso',0,-.0,0,.345,.1,.25,o.belt||bt);a('limb','torso',0,.61,.0,.13,.2,.13,sk);
  if(o.skirt)a('bell','torso',0,-.24,0,o.skirtW||.82,o.skirtH||.56,(o.skirtW||.82)*.82,o.skirt);
  // head
  a(o.male?'headm':'head','head',0,.3,0,o.male?.58:.62,.66,o.male?.6:.62,o.mask||sk,0,0,0,'face');for(const s of [-1,1])a('sph','head',.3*s,.27,-.01,.07,.13,.1,sk);
  if(o.hair){const H=o.hair;a('head','head',0,.325,-.012,.7,.73,.71,H,0,0,0,'hair',o.fringe||[.17,.2,3.1,.02]);
    if(!o.short)for(const s of [-1,1])a('lock','head',.29*s,.36-(o.side||.46)/2,.09,.15,o.side||.46,.12,H,0,s<0?PI:0,.1*s,'lock');
    for(let i=0;i<(o.back==null?7:o.back);i++){const u=i/6*2-1;a('lock','head',u*.26,.33-(o.long||.42)/2,-.24+Math.abs(u)*.09,.24,o.long||.42,.2,H,.12,u<0?PI:0,(u<0?-1:1)*(-.12-Math.abs(u)*.12),'lock');}
    if(o.ahoge)a('lock','head',.02,.76,-.02,.07,.3,.06,H,PI-.3,0,.5,'lock');}
  return P;}
const M={},add=(id,m)=>{m.id=id;M[id]=m;};
// Akkhara - detective
add('sleuth',{rim:'#ffd9a0',face:{male:1,iris:'#a8642a',iris2:'#ffcf7a',sharp:.35,mouth:'smirk',brow:'#3a2a2a',blush:.18},hold:{armR:[-1.05,0,-.05],armL:[.15,0,-.12]},parts:[...human({male:1,top:'#f4efe6',sleeve:'#a87b50',bottom:'#38344a',shoe:'#4a3026',hair:'#4a3640',belt:'#4a3026',skirt:'#a87b50',skirtW:.86,skirtH:.74,back:7,long:.2,fringe:[.13,.24,2.6,.1],side:.22}),
  ['bustm','torso',0,.31,-.012,.59,.68,.35,'#a87b50'],['box','torso',0,.32,.15,.17,.5,.07,'#f4efe6'],['limb','torso',0,.34,.19,.07,.4,.03,'#b8323e'],['lock','torso',-.13,.44,.165,.16,.34,.05,'#8a6240',0,PI,.35],['lock','torso',.13,.44,.165,.16,.34,.05,'#8a6240',0,0,-.35],['cyl','torso',0,.02,0,.42,.08,.32,'#5a3a28'],['box','torso',0,.02,.165,.1,.1,.03,'#ffd77a'],
  ['cyl','head',0,.53,-.01,1.0,.035,.98,'#8a6240',-.1,0,.05],['tap','head',0,.68,-.04,.64,.3,.62,'#a87b50',-.1,0,.05],['cyl','head',0,.575,-.02,.665,.08,.645,'#4a2a2e',-.1,0,.05],
  ['ring','wpn',0,-.02,.24,.42,1.4,.42,'#ffd05a',PI/2,0,0,1],['cyl','wpn',0,-.02,.24,.36,.02,.36,'#d8f4ff',PI/2,0,0,1],['cyl','wpn',0,-.0,.02,.045,.26,.045,'#6a4228',PI/2,0,0]]});
// De Ming - taoist
add('deming',{rim:'#ffd08a',face:{male:1,iris:'#8a3a1a',iris2:'#ffb060',sharp:.25,mouth:'smile',blush:.16,brow:'#2a2028'},cam:{dist:5,ty:1.24},hold:{armR:[-.75,0,.35],armL:[-1.25,.2,.2],wpn:[-.35,.35,0]},parts:[...human({male:1,top:'#f0b93a',bottom:'#faf4e6',shoe:'#26222e',belt:'#26222e',hair:'#2e2734',skirt:'#f0b93a',skirtH:.86,skirtW:.9,bell:'#f0b93a',short:1,back:3,long:.8,fringe:[.24,.1,2,0]}),
  ['bell','torso',0,-.32,-.01,.74,.92,.6,'#faf4e6'],['box','torso',0,-.18,.31,.17,.62,.02,'#c8322a',-.17,0,0],['cyl','torso',0,.36,.155,.26,.02,.26,'#fff8ea',PI/2,0,0],['sph','torso',-.0,.41,.17,.12,.12,.03,'#26222e'],['sph','torso',0,.31,.17,.12,.12,.03,'#c8322a'],
  ['lock','torso',-.1,.5,.14,.12,.46,.04,'#c8322a',0,0,.2],['lock','torso',.1,.5,.14,.12,.46,.04,'#c8322a',0,PI,-.2],['tap','head',0,.72,-.03,.5,.32,.44,'#26222e'],['box','head',0,.88,-.03,.66,.05,.5,'#f0b93a'],['sph','head',0,.7,.2,.13,.13,.05,'#ff5a3a',0,0,0,1],['limb','head',-.31,.72,.12,.02,.4,.02,'#c8322a'],['limb','head',.31,.72,.12,.02,.4,.02,'#c8322a'],
  ['box','wpn',0,.0,.5,.07,.03,.9,'#c07a48'],['box','wpn',0,0,.08,.2,.05,.05,'#8a4a28'],['limb','wpn',0,-.12,-.08,.04,.24,.04,'#e0402e'],
  ...[0,1,2,3,4,5].flatMap(i=>{const a=i/6*TW,x=sin(a)*.86,z=cos(a)*.86,y=1.15+sin(i*2)*.14;return [['box','fx',x,y,z,.16,.34,.012,'#ffe27a',0,a,0,1],['box','fx',x*1.012,y+.02,z*1.012,.035,.24,.012,'#d8321e',0,a,0,1],['box','fx',x*1.012,y+.08,z*1.012,.1,.03,.012,'#d8321e',0,a,0,1],['box','fx',x*1.012,y-.03,z*1.012,.1,.03,.012,'#d8321e',0,a,0,1]];})]});
// Saika - seal ninja
add('saika',{rim:'#8affe0',face:{iris:'#0a9a80',iris2:'#8affdc',sharp:.75,angry:.55,mouth:'none',blush:.12,brow:'#8a9ab8',lash:'#1a2438',extra:(c,ey)=>{c.fillStyle='#22304a';c.beginPath();c.moveTo(0,ey+52);c.quadraticCurveTo(256,ey+26,512,ey+52);c.lineTo(512,512);c.lineTo(0,512);c.fill();c.strokeStyle='#16d8b0';c.lineWidth=7;c.beginPath();c.moveTo(0,ey+54);c.quadraticCurveTo(256,ey+28,512,ey+54);c.stroke();}},hold:{armL:[-1.0,.35,.5],armR:[-1.0,-.35,-.5]},parts:[...human({top:'#2a3a58',sleeve:'#2a3a58',fore:'#e8eef8',bottom:'#22304a',sock:'#e8eef8',shoe:'#1a2438',belt:'#16c8a4',glove:'#1a2438',hair:'#dfe8f8',skirt:'#2a3a58',skirtH:.3,skirtW:.62,fringe:[.13,.3,2.5,.14],back:5,long:.34}),
  ['lock','head',.1,.06,-.62,.24,1.1,.2,'#dfe8f8',.62,0,.22,'lock'],['lock','head',.0,.0,-.6,.18,1.0,.15,'#c8d4ec',.5,PI,-.05,'lock'],['cyl','head',0,.47,-.33,.15,.1,.15,'#16c8a4',.7,0,0],
  ['ring','torso',0,.58,.0,.38,5,.36,'#16c8a4',0,0,0,1],['bell','torso',0,.54,0,.42,.17,.4,'#16c8a4'],['lock','cape',-.05,-.32,-.1,.2,1.15,.04,'#16c8a4',.55,PI,-.25],['lock','cape',.08,-.26,-.12,.16,.95,.04,'#0fa088',.75,0,.35],['lock','torso',-.09,.4,.13,.13,.6,.04,'#e8eef8',0,0,-.05],
  ['cyl','torso',0,.3,-.25,.045,.95,.045,'#1a2438',0,0,.75],['cyl','torso',-.2,.54,-.25,.11,.03,.11,'#ffd05a',0,0,.75],...[0,1,2,3].map(i=>{const a=i/4*TW;return ['tri','fx',sin(a)*.8,1.15+cos(i*3)*.2,cos(a)*.8,.1,.3,.02,'#c0fff0',PI/2,0,-a,1];})]});
// Elio - puppeteer with Bella
add('elio',{rim:'#ffb0e0',cam:{dist:4.9,tx:.14},face:{male:1,iris:'#c8327e',iris2:'#ffa8d8',sharp:.15,mouth:'smile',blush:.3,brow:'#b88a3a',extra:(c,ey)=>{c.fillStyle='#d8488e';c.save();c.translate(348,ey+66);c.rotate(.78);c.fillRect(-9,-9,18,18);c.restore();}},hold:{armR:[-1.5,0,.12],armL:[-.35,0,-.35]},parts:[...human({male:1,top:'#fdf6f0',sleeve:'#7a2258',bottom:'#30203a',shoe:'#241830',glove:'#ffffff',hair:'#f8d27a',belt:'#ffd05a',back:7,long:.24,side:.24,fringe:[.13,.24,2.9,.16],ahoge:1}),
  ['bustm','torso',0,.31,-.012,.58,.68,.345,'#7a2258'],['box','torso',0,.32,.145,.16,.48,.07,'#fdf6f0'],['sph','torso',-.06,.55,.17,.13,.09,.05,'#ff5aac'],['sph','torso',.06,.55,.17,.13,.09,.05,'#ff5aac'],['sph','torso',0,.55,.19,.05,.05,.04,'#ffd05a'],['cape','torso',0,-.28,-.02,.66,.66,.5,'#7a2258'],['cape','cape',0,-.42,-.04,.9,1.0,.6,'#e04a96'],
  ['cyl','head',.13,.62,-.02,.5,.025,.5,'#30203a',0,0,-.24],['cyl','head',.18,.8,-.02,.33,.34,.33,'#3c2848',0,0,-.24],['cyl','head',.145,.67,-.02,.345,.07,.345,'#ff5aac',0,0,-.24],
  ['box','wpn',0,-.02,0,.42,.04,.04,'#d8a058',0,.5,0],['box','wpn',0,-.02,0,.04,.04,.42,'#d8a058',0,.5,0],
  ['head','pet',.82,.86,.3,.33,.34,.33,'#fff0e6',0,0,0,'face'],['head','pet',.82,.875,.29,.375,.385,.38,'#6a4aa8',0,0,0,'hair',[.17,.16,3.4,0]],['lock','pet',.65,.8,.24,.12,.5,.1,'#6a4aa8',0,PI,-.25,'lock'],['lock','pet',.99,.8,.24,.12,.5,.1,'#6a4aa8',0,0,.25,'lock'],['bell','pet',.82,.48,.28,.46,.44,.4,'#ff8ac4'],['bell','pet',.82,.5,.28,.4,.32,.36,'#ffffff'],['bust','pet',.82,.64,.28,.2,.2,.14,'#ff8ac4'],['limb','pet',.7,.62,.28,.05,.24,.05,'#fff0e6',0,0,-.9],['limb','pet',.94,.62,.28,.05,.24,.05,'#fff0e6',0,0,.9],['limb','pet',.77,.2,.28,.055,.24,.055,'#fff0e6'],['limb','pet',.87,.2,.28,.055,.24,.055,'#fff0e6'],['sph','pet',.74,1.07,.24,.16,.1,.07,'#ff5aac',0,0,.4],['sph','pet',.9,1.07,.24,.16,.1,.07,'#ff5aac',0,0,-.4],
  ['cyl','pet',.7,1.3,.22,.008,.9,.008,'#ffd8f0',0,0,.32,1],['cyl','pet',.88,1.35,.22,.008,.9,.008,'#ffd8f0',0,0,.12,1]]});
// robots
const bot=(c1,c2,g)=>[['box','torso',0,.32,0,.66,.5,.46,c1],['box','torso',0,.04,0,.42,.2,.34,c2],['box','torso',0,.33,.21,.38,.26,.08,c2],['sph','torso',0,.33,.25,.19,.19,.08,g,0,0,0,1],['ring','torso',0,.33,.27,.27,1.6,.27,c1,PI/2,0,0,1],
  ['sph','head',0,.14,0,.52,.46,.5,c1],['sph','head',0,.14,.07,.46,.3,.4,'#101624'],['limb','head',-.1,.15,.26,.07,.13,.04,g,0,0,0,1],['limb','head',.1,.15,.26,.07,.13,.04,g,0,0,0,1],['cyl','head',-.27,.14,0,.15,.07,.15,c2,0,0,PI/2],['cyl','head',.27,.14,0,.15,.07,.15,c2,0,0,PI/2],
  ...[-1,1].flatMap(s=>{const r=s<0?'armL':'armR',l=s<0?'legL':'legR';return [['sph',r,.13*s,.02,0,.36,.34,.4,c1],['sph',r,.13*s,.05,.17,.13,.13,.08,g,0,0,0,1],['cyl',r,.13*s,-.22,0,.13,.28,.13,c2],['box',r,.13*s,-.46,.02,.25,.34,.28,c1],['sph',r,.13*s,-.65,.03,.18,.16,.2,c2],
    ['cyl',l,.03*s,-.2,0,.15,.4,.15,c2],['box',l,.04*s,-.5,.01,.25,.36,.28,c1],['box',l,.04*s,-.76,.05,.28,.18,.42,c2]];})];
add('sentry',{rim:'#a8f0ff',cam:{dist:4.6},parts:[...bot('#f4f7ff','#4a5a80','#3ae4ff'),['lock','head',-.2,.42,-.02,.12,.34,.08,'#ff8a3a',PI-.2,PI,.5],['lock','head',.2,.42,-.02,.12,.34,.08,'#ff8a3a',PI-.2,0,-.5],['box','torso',-.21,.5,-.26,.18,.5,.18,'#4a5a80',.25,0,.1],['box','torso',.21,.5,-.26,.18,.5,.18,'#4a5a80',.25,0,-.1],['cone','torso',-.23,.12,-.34,.16,.34,.16,'#ffb04a',PI-.25,0,0,1].map((v,i)=>i===9?-.25:v),['cone','torso',.23,.12,-.34,.16,.34,.16,'#ffb04a',-.25,0,0,1],['box','armL',-.13,-.44,.2,.44,.62,.06,'#ff8a3a'],['box','armL',-.13,-.44,.235,.3,.46,.04,'#f4f7ff'],
  ...[0,1,2].flatMap(i=>{const a=i/3*TW,x=sin(a)*.92,z=cos(a)*.92;return [['sph','fx',x,1.72,z,.22,.13,.22,'#f4f7ff'],['sph','fx',x*1.08,1.72,z*1.08,.08,.08,.08,'#3ae4ff',0,0,0,1],['ring','fx',x,1.72,z,.34,1,.34,'#3ae4ff',0,0,0,1]];})]});
// Zorb - alien
add('zorb',{rim:'#d8ffa0',fly:1,cam:{dist:5.3,ty:1.42},face:{noshade:1,iris:'#1a1030',iris2:'#7a4aff',lash:'#1a3a2a',w:58,h:62,x:96,y:300,sharp:.6,mouth:'smile',brow:'rgba(0,0,0,0)',blush:.2},hold:{armL:[-.5,0,-.5],armR:[-.5,0,.5]},parts:[
  ['head','head',0,.36,0,.84,.8,.78,'#8ee88a',0,0,0,'face'],['sph','head',0,.55,-.07,.84,.6,.76,'#a4f49a'],...[-1,1].flatMap(s=>[['cyl','head',.23*s,1.0,-.05,.035,.42,.035,'#6ac86a',0,0,-.28*s],['sph','head',(.2+.1)*s,1.17,-.05,.13,.13,.13,'#fff27a',0,0,0,1],['sph','head',.26*s,.7,.2,.1,.06,.04,'#d8ffb0',0,.5*s,0,1]]),
  ['bust','torso',0,.28,0,.42,.6,.28,'#6a58e8'],['sph','torso',0,.36,.13,.16,.16,.08,'#b8ff7a',0,0,0,1],['bell','torso',0,-.14,0,.7,.42,.6,'#6a58e8'],['bell','torso',0,.53,0,.5,.13,.42,'#b8ff7a'],
  ...[-1,1].flatMap(s=>{const r=s<0?'armL':'armR';return [['limb',r,0,-.28,0,.12,.62,.12,'#8ee88a'],['sph',r,0,-.6,0,.15,.15,.13,'#a4f49a']];}),...[0,1,2,3,4,5].map(i=>{const a=i/6*TW;return ['lock','root',sin(a)*.15,.38,cos(a)*.13,.16,.62,.14,i%2?'#8ee88a':'#6ac86a',cos(a)*-.2,i%2?PI:0,sin(a)*.25];}),
  ['ring','fx',0,1.1,0,1.5,1.2,1.5,'#b8ff7a',.35,0,0,1],['ring','fx',0,1.1,0,1.3,1.2,1.3,'#7ad8ff',-.4,0,.3,1],...[0,1,2].map(i=>['sph','fx',sin(i*2.1)*.72,1.1,cos(i*2.1)*.72,.1,.1,.1,['#ff8ad0','#7ad8ff','#fff27a'][i],0,0,0,1])]});
// Count Dracula
add('dracula',{rim:'#ff7a90',face:{male:1,iris:'#c8102e',iris2:'#ff8a7a',slit:1,sharp:.9,angry:.5,mouth:'fang',blush:0,lash:'#1a1020',brow:'#1a1420',bw:10},hold:{armR:[-1.25,0,.25],armL:[-.2,0,-.25]},parts:[...human({male:1,skin:'#f2e8f2',top:'#fbf6f6',sleeve:'#2a1a2c',bottom:'#221826',shoe:'#160e18',belt:'#8a1230',glove:'#fbf6f6',hair:'#2a2336',back:7,long:.3,fringe:[.2,.26,1.5,.33],side:.24}),
  ['bustm','torso',0,.29,-.004,.56,.62,.325,'#8a1230'],['box','torso',0,.4,.14,.15,.3,.06,'#fbf6f6'],['bell','torso',0,.44,.16,.13,.22,.07,'#ffffff'],['sph','torso',0,.54,.18,.09,.09,.05,'#ff2a48',0,0,0,1],['bustm','torso',0,.31,-.03,.6,.68,.33,'#2a1a2c'],
  ['lock','head',0,.62,.2,.18,.36,.1,'#2a2336',-.9,0,.3,'lock'],['wing','torso',-.34,.74,-.1,.42,.62,.4,'#b01638',.1,.7,.5],['wing','torso',.34,.74,-.1,.42,.62,.4,'#b01638',.1,-.7,-.5],['cape','cape',0,-.62,-.05,1.35,1.36,.92,'#241626'],['cape','cape',0,-.6,-.0,1.24,1.3,.84,'#b01638'],
  ['sph','wpn',0,-.2,.05,.2,.2,.2,'#ff2a48',0,0,0,1],['ring','wpn',0,-.2,.05,.38,1,.38,'#ff8a9a',.4,0,.3,1],
  ...[0,1,2,3].flatMap(i=>{const a=i/4*TW,x=sin(a)*1.0,z=cos(a)*1.0,y=1.35+sin(i*2.4)*.4;return [['sph','fx',x,y,z,.09,.1,.09,'#3a1428'],['wing','fx',x-.12,y+.03,z,.16,.26,.3,'#3a1428',0,0,1.2],['wing','fx',x+.12,y+.03,z,.16,.26,.3,'#3a1428',0,0,-1.2]];})]});
// Rattikan - reaper, three forms
const scythe=(sf,bl,gl)=>[['cyl','wpn',0,.24,0,.045,2.1,.045,sf],['blade','wpn',.34,1.24,0,1.2,1.05,.9,bl],['sph','wpn',0,1.27,0,.15,.15,.15,gl,0,0,0,1],['ring','wpn',0,1.27,0,.26,1.4,.26,sf,PI/2,0,0,1],['tap','wpn',0,-.86,0,.17,.2,.17,sf],['sph','wpn',0,-.88,0,.13,.12,.13,gl,0,0,0,1],['limb','wpn',.07,1.0,0,.03,.34,.03,gl,0,0,.15,1]];
const rface=(a,b,x)=>({iris:a,iris2:b,sharp:.45,mouth:'line',blush:.2,brow:'#5a6088',lash:'#20203c',...x});
add('rattikan',{rim:'#b8c8ff',cam:{dist:5.5,ty:1.34,tx:.16},face:rface('#4a68e8','#b8d0ff'),hold:{armR:[-.95,0,.35],wpn:[.95,0,-.32]},parts:[...human({skin:'#fff0ec',top:'#33304a',bottom:'#fff0ec',sock:'#33304a',shoe:'#22203a',belt:'#8ab0ff',hair:'#6a78b8',skirt:'#33304a',skirtH:.42,skirtW:.78,bell:'#33304a',back:7,long:1.15,side:.6,fringe:[.13,.2,3.4,.05],ahoge:1}),
  ['bell','torso',0,-.22,0,.72,.46,.6,'#8ab0ff'],['lock','torso',-.08,.44,.15,.1,.42,.04,'#ffffff',0,0,-.05],['lock','torso',.08,.44,.15,.1,.42,.04,'#ffffff',0,PI,.05],['sph','torso',0,.5,.17,.1,.1,.05,'#8ad0ff',0,0,0,1],['cape','cape',0,-.32,-.04,.95,.8,.66,'#22203a'],['lock','head',.27,.6,.05,.14,.32,.05,'#f4f0ff',PI-.2,0,-.7],['sph','head',.27,.5,.1,.12,.12,.08,'#8ad0ff',0,0,0,1],...scythe('#5a5a80','#dfe8ff','#8ad0ff')]});
add('rattikan1',{rim:'#d8f0ff',cam:{dist:5.5,ty:1.34,tx:.16},face:rface('#2a7ae8','#b0f0ff',{sharp:.6}),hold:{armR:[-1.1,0,.45],armL:[-.3,0,-.45],wpn:[1.1,0,-.38]},parts:[...human({skin:'#fff2f0',top:'#f6f9ff',bottom:'#fff2f0',sock:'#f6f9ff',shoe:'#5a7ae0',belt:'#5a8aff',hair:'#c0d0ff',skirt:'#f6f9ff',skirtH:.5,skirtW:.95,bell:'#f6f9ff',back:7,long:1.35,side:.66,fringe:[.13,.2,3.4,.05],ahoge:1}),
  ['bell','torso',0,-.24,0,.86,.58,.72,'#8ab4ff'],['lock','torso',-.08,.44,.15,.1,.5,.04,'#5a8aff',0,0,-.05],['lock','torso',.08,.44,.15,.1,.5,.04,'#5a8aff',0,PI,.05],['sph','torso',0,.5,.17,.12,.12,.05,'#aef0ff',0,0,0,1],['cape','cape',0,-.5,-.05,1.15,1.15,.8,'#dce8ff'],['blade','torso',-.05,1.02,-.42,1.5,1.5,.6,'#d8f0ff',0,0,1.2,1],...[-1,1].map(s=>['lock','head',.26*s,.62,.02,.13,.38,.05,'#ffffff',PI-.2,s<0?PI:0,-.7*s]),...scythe('#a8b8f0','#ffffff','#8ae8ff')]});
add('rattikan2',{rim:'#ffe8b0',fly:1,cam:{dist:5.9,ty:1.52},face:rface('#e89a1a','#fff0a0',{sharp:.75,angry:.25,brow:'#c8b8e8'}),hold:{armR:[-1.1,0,.75],armL:[-.8,0,-.95],wpn:[1.1,0,-.55]},parts:[...human({skin:'#fff4f0',top:'#2a1e58',bottom:'#fff4f0',sock:'#2a1e58',shoe:'#ffd05a',belt:'#ffd05a',cuff:'#ffd05a',hair:'#fbf4ff',skirt:'#2a1e58',skirtH:.6,skirtW:1.1,bell:'#3a2a78',back:7,long:1.7,side:.8,fringe:[.13,.2,3.4,.05],ahoge:1}),
  ['bell','torso',0,-.26,0,1.0,.7,.84,'#ffd05a'],['bell','torso',0,-.24,.0,1.02,.62,.86,'#6a50c8'],['sph','torso',0,.44,.16,.14,.18,.06,'#ffe88a',0,0,0,1],...[-2,-1,0,1,2].map(i=>['lock','head',i*.1,.78-Math.abs(i)*.03,.0,.07,.3-Math.abs(i)*.04,.05,'#ffd05a',PI,i<0?PI:0,-i*.16,1]),['ring','torso',0,1.02,-.4,1.35,1.6,1.35,'#ffd98a',PI/2,0,0,1],['ring','torso',0,1.02,-.42,1.7,1.1,1.7,'#b0a0ff',PI/2,0,0,1],
  ...[-1,1].flatMap(s=>[0,1,2,3].map(i=>['wing','cape',(.36+i*.19)*s,.55-i*.3,-.24-i*.03,.7-i*.05,1.35-i*.16,.6,['#ffffff','#e4d8ff','#c0acff','#8a78e0'][i],0,.2*s,-(.8+i*.33)*s])),...scythe('#ffd98a','#fff8d8','#ffe88a')]});
// ---------- enemies ----------
const dim=(x)=>human(x);
add('m_forgot',{rim:'#a8b8e0',face:{male:1,w:1,h:1,mouth:'none',blush:0,brow:'rgba(0,0,0,0)',lash:'rgba(0,0,0,0)',extra:c=>{const g=c.createRadialGradient(256,290,10,256,290,150);g.addColorStop(0,'rgba(20,20,44,1)');g.addColorStop(.7,'rgba(30,30,60,.95)');g.addColorStop(1,'rgba(40,40,70,0)');c.fillStyle=g;c.fillRect(80,120,352,340);c.fillStyle='#b8d0ff';for(const x of [214,298]){c.beginPath();c.arc(x,280,8,0,7);c.fill();}}},hold:{armL:[-.8,0,0],armR:[-.6,0,0],head:[.18,0,.12]},parts:[...dim({male:1,skin:'#c8ccdc',top:'#6a7294',bottom:'#4a506e',shoe:'#343850',hair:'#7a84a8',skirt:'#6a7294',skirtH:.6,long:.36}),['cape','cape',0,-.4,-.03,.9,.9,.6,'#4a506e']]});
add('m_lamp',{rim:'#ffc080',cam:{dist:4.8},hold:{armR:[-.9,0,.3],wpn:[.9,0,-.28]},parts:[...dim({top:'#3a3f5c',bottom:'#2c3048',belt:'#d8a04a',shoe:'#1e2136',glove:'#d8a04a',skin:'#2c3048',skirt:'#3a3f5c',skirtH:.7}).filter(q=>q[1]!=='head'),['box','head',0,.28,0,.42,.5,.42,'#ff9a3a',0,0,0,1],...[[-1,-1],[1,-1],[-1,1],[1,1]].map(([x,z])=>['cyl','head',.2*x,.28,.2*z,.05,.54,.05,'#3a2c30']),['tap','head',0,.62,0,.58,.2,.58,'#4a3638'],['cone','head',0,.78,0,.2,.2,.2,'#4a3638'],['cyl','head',0,.02,0,.52,.07,.52,'#4a3638'],['sph','head',-.08,.3,.2,.06,.1,.04,'#3a1808',0,0,0,2],['sph','head',.08,.3,.2,.06,.1,.04,'#3a1808',0,0,0,2],['cape','cape',0,-.42,-.03,1,.96,.66,'#2c3048'],['cyl','wpn',0,.1,0,.045,1.8,.045,'#8a6a4a'],['lock','wpn',0,1.1,0,.16,.5,.05,'#e8ecff',PI,0,0]]});
add('m_doll',{rim:'#ffb0d8',face:{iris:'#d81a5a',iris2:'#ff9ac0',mouth:'smirk',sharp:.2,blush:.5,brow:'#8a6a5a',extra:(c,ey)=>{c.strokeStyle='rgba(60,30,50,.8)';c.lineWidth=5;c.beginPath();c.moveTo(300,170);c.lineTo(326,214);c.lineTo(312,240);c.moveTo(326,214);c.lineTo(352,222);c.stroke();}},hold:{armR:[-1.1,0,.25],armL:[-1.1,0,-.25]},parts:[...dim({skin:'#fff4ee',top:'#6a2c58',sleeve:'#fff4ee',bottom:'#fff4ee',shoe:'#6a2c58',belt:'#ffd05a',hair:'#d8c0a0',skirt:'#6a2c58',skirtH:.52,skirtW:.98,long:.6}),['bell','torso',0,-.25,0,.9,.6,.76,'#fff4ee'],['cyl','torso',0,.34,.15,.24,.03,.24,'#ffe0a0',PI/2,0,0],['box','torso',0,.38,.172,.02,.1,.01,'#3a2030'],['box','torso',.03,.34,.172,.08,.02,.01,'#3a2030'],['ring','torso',0,.32,-.34,.34,3,.34,'#ffd05a',PI/2,0,0,1],['cyl','torso',0,.32,-.24,.05,.2,.05,'#ffd05a',PI/2,0,0],['lock','armR',0,-.86,.02,.09,.5,.03,'#e8f0ff'],['lock','armL',0,-.86,.02,.09,.5,.03,'#e8f0ff']]});
add('m_echo',{rim:'#e0f0ff',fly:1,cam:{ty:1.22,dist:4.5},face:{noshade:1,iris:'#2a4a8a',iris2:'#a0d0ff',mouth:'open',blush:.3,brow:'rgba(0,0,0,0)',h:64},parts:[['head','head',0,.06,0,.66,.66,.64,'#eaf4ff',0,0,0,'face'],['bell','torso',0,.3,0,.8,.76,.7,'#cfe4ff'],...[0,1,2,3,4].map(i=>['lock','torso',(i-2)*.13,-.16,.02,.18,.44,.16,'#bcd8ff',.1,i<2?PI:0,(i-2)*.08]),['limb','armL',.02,-.1,.1,.12,.3,.12,'#eaf4ff',-1,0,-.5],['limb','armR',-.02,-.1,.1,.12,.3,.12,'#eaf4ff',-1,0,.5],['ring','fx',0,1.05,0,1.5,1,1.5,'#9ad0ff',.2,0,0,1],['lock','head',0,.48,0,.2,.5,.18,'#eaf4ff',PI,0,.2]]});
add('m_warden',{rim:'#ffe08a',ol:.02,cam:{dist:5.9,ty:1.42},hold:{armR:[-1,0,.4],armL:[-.3,0,-.3],wpn:[1,0,-.35]},parts:[...bot('#a8763a','#4a3428','#ffd05a'),['cyl','torso',0,.34,.26,.5,.05,.5,'#fff6dc',PI/2,0,0],['ring','torso',0,.34,.285,.54,3,.54,'#ffd05a',PI/2,0,0,1],['box','torso',0,.42,.295,.03,.18,.015,'#3a2418'],['box','torso',.06,.34,.295,.14,.03,.015,'#3a2418'],['cone','head',0,.5,0,.44,.42,.42,'#6a4830'],['sph','head',0,.74,0,.12,.12,.12,'#ffd05a',0,0,0,1],['cape','cape',0,-.5,-.12,1.3,1.2,.9,'#8a2a30'],['cyl','wpn',.1,.25,0,.07,2.2,.07,'#ffd98a'],['tri','wpn',.1,1.5,0,.4,.46,.08,'#fff2c0'],['ring','wpn',.1,1.2,0,.5,2.4,.5,'#ffd05a',PI/2,0,0,1],['ring','fx',0,1.2,0,2.1,1.6,2.1,'#ffd05a',1.2,0,0,1],...[...Array(8)].map((_,i)=>['box','fx',sin(i/8*TW)*1,1.2+cos(i/8*TW)*.93,cos(i/8*TW)*.36,.07,.07,.07,'#fff2c0',0,0,0,1])]});
add('m_proto',{rim:'#ff8a8a',ol:.02,cam:{dist:4.9,ty:1.16},parts:[...bot('#4c5270','#262a40','#ff3a4a'),...[-1,1].flatMap(s=>[['cyl','torso',.36*s,.72,-.08,.17,.8,.17,'#262a40',1.2,0,0],['cyl','torso',.36*s,.86,.3,.2,.08,.2,'#ff3a4a',1.2,0,0,1],['lock','head',.2*s,.4,0,.14,.5,.1,'#ff3a4a',PI-.2,s<0?PI:0,-.4*s,1]]),['blade','armL',-.1,-.9,.1,1,.9,.8,'#dfe8ff',0,-PI/2,-.6],['cape','cape',0,-.42,-.16,1.1,1,.7,'#7a1628']]});
const sword=(bl,gd,e)=>[['box','wpn',0,0,.62,.1,.028,1.15,bl,0,0,0,e||0],['cone','wpn',0,0,1.27,.1,.18,.03,bl,PI/2,0,0,e||0],['box','wpn',0,0,.05,.3,.06,.06,gd],['cyl','wpn',0,0,-.06,.045,.18,.045,'#3a2a3a',PI/2,0,0]];
const armor=(c,g)=>[['bustm','torso',0,.32,0,.6,.66,.38,c],['box','torso',0,.4,.18,.14,.14,.05,g,0,0,PI/4],['sph','armL',-.03,.03,0,.32,.26,.32,c],['sph','armR',.03,.03,0,.32,.26,.32,c],['ring','armL',-.03,-.04,0,.32,1.4,.32,g,0,0,0,1],['ring','armR',.03,-.04,0,.32,1.4,.32,g,0,0,0,1]];
add('m_dark',{rim:'#ff7a9a',ol:.018,cam:{dist:4.8},face:{male:1,iris:'#d81040',iris2:'#ff9a8a',sharp:.7,angry:.7,mouth:'line',blush:0,brow:'#6a7090'},hold:{armR:[-.7,0,.25],armL:[-.3,0,-.25]},parts:[...dim({male:1,skin:'#ece4f0',top:'#3a3254',bottom:'#2a243e',shoe:'#1e1a30',glove:'#2a243e',belt:'#ff3a6a',hair:'#98a4c8',long:.34}),...armor('#443a64','#ff3a6a'),['cape','cape',0,-.58,-.06,1.2,1.3,.84,'#8a1636'],['sph','armL',-.06,-.44,.16,.5,.64,.1,'#443a64'],['sph','armL',-.06,-.44,.2,.22,.3,.06,'#ff3a6a',0,0,0,1],...sword('#ff6a88','#ffd05a',1),['lock','head',-.28,.56,0,.12,.42,.1,'#2a243e',PI,PI,.5],['lock','head',.28,.56,0,.12,.42,.1,'#2a243e',PI,0,-.5]]});
add('m_pailin',{rim:'#e8d0ff',fly:1,cam:{dist:5,ty:1.28},face:{iris:'#7a3ae0',iris2:'#e8b8ff',mouth:'line',blush:.35,brow:'#7a8ab8',h:62},hold:{armR:[-1,0,.7],armL:[-1,0,-.7]},parts:[...dim({skin:'#fff0f0',top:'#b8a0f0',bottom:'#fff0f0',sock:'#fff',shoe:'#8a70d0',belt:'#fff',hair:'#a8c0f0',skirt:'#b8a0f0',skirtH:.7,skirtW:1.1,bell:'#e8dcff',back:7,long:1.5,side:.7,ahoge:1}),['bell','torso',0,-.3,0,.98,.8,.82,'#ffffff'],['sph','head',-.27,.52,.12,.18,.12,.08,'#ffd05a',0,0,.4],['sph','head',-.15,.57,.14,.16,.11,.08,'#ffd05a',0,0,-.3],...[-1,1].flatMap(s=>[0,1].map(i=>['wing','cape',(.36+i*.2)*s,.4-i*.42,-.2,.75,1.2-i*.25,.5,i?'#b8c8ff':'#e8dcff',0,.2*s,-(.95+i*.55)*s,1])),['ring','fx',0,1.2,0,2,1.2,2,'#c8a8ff',.3,0,0,1],...[0,1,2,3].map(i=>['sph','fx',sin(i*1.57)*.96,1.2+cos(i*1.57)*.29,cos(i*1.57)*.92,.14,.14,.14,['#ffb0e0','#b0d8ff','#ffe8a0','#d0b0ff'][i],0,0,0,1])]});
const lampH=(g)=>[['box','armL',0,-.86,0,.26,.32,.26,g,0,0,0,1],['tap','armL',0,-.67,0,.34,.1,.34,'#a87a3a'],['cyl','armL',0,-1.04,0,.32,.05,.32,'#a87a3a'],...[[-1,-1],[1,-1],[-1,1],[1,1]].map(([x,z])=>['cyl','armL',.13*x,-.86,.13*z,.03,.34,.03,'#a87a3a'])];
add('m_arun',{rim:'#fff0c0',ol:.018,cam:{dist:5,ty:1.24},face:{male:1,iris:'#b87a1a',iris2:'#ffe89a',sharp:.3,mouth:'line',blush:.08,brow:'#d8d0c8'},hold:{armL:[-1.1,0,-.25],armR:[-.5,0,.3]},parts:[...dim({male:1,skin:'#f8e0d0',top:'#fbf6ec',bottom:'#e8dcc8',shoe:'#c8984a',glove:'#c8984a',belt:'#ffd05a',hair:'#fbf6f0',long:.9,skirt:'#fbf6ec',skirtH:.72,skirtW:.86}),...armor('#fbf2e0','#ffd05a'),['cape','cape',0,-.62,-.06,1.3,1.4,.9,'#fff8ea'],['ring','torso',0,1,-.32,1.2,1.8,1.2,'#ffe08a',PI/2,0,0,1],...sword('#fffbe0','#ffd05a'),...lampH('#8a90b8')]});
add('m_arun2',{rim:'#ffc080',fly:1,ol:.02,cam:{dist:5.9,ty:1.5},face:{male:1,iris:'#ff5a0a',iris2:'#fff08a',sharp:.95,angry:.8,mouth:'open',blush:0,brow:'#ffb04a',lash:'#3a1010'},hold:{armL:[-1.35,0,-1],armR:[-.9,0,1]},parts:[...dim({male:1,skin:'#f8d8c8',top:'#3a1e3a',bottom:'#2a1630',shoe:'#ff8a2a',glove:'#ff8a2a',belt:'#ffb04a',hair:'#ffd87a',long:1.4,skirt:'#3a1e3a',skirtH:.8,skirtW:1.05}),...armor('#4a2444','#ff9a3a'),...[...Array(12)].map((_,i)=>{const a=i/12*TW,r=i%2?.86:.98;return ['cone','torso',sin(a)*r,1.0+cos(a)*r,-.4,.12,i%2?.34:.6,.05,i%2?'#ffe08a':'#ff9a3a',0,0,-a,1];}),['ring','torso',0,1,-.38,1.4,2.2,1.4,'#ffd05a',PI/2,0,0,1],...[-1,1].flatMap(s=>[0,1,2].map(i=>['wing','cape',(.38+i*.22)*s,.5-i*.36,-.22-i*.03,.8,1.45-i*.2,.6,['#ff9a3a','#d8402a','#7a1a34'][i],0,.2*s,-(.85+i*.38)*s])),...sword('#ffd87a','#ff8a2a',1),...lampH('#ffe88a')]});
add('m_flame',{rim:'#fff0a0',fly:1,cam:{ty:1.15,dist:3.6},face:{noshade:1,iris:'#a83a0a',iris2:'#ffb04a',mouth:'smile',blush:.5,brow:'rgba(0,0,0,0)'},parts:[['head','torso',0,.24,0,.64,.64,.6,'#fff2b0',0,0,0,'face'],['lock','torso',-.05,.62,0,.5,.7,.44,'#ffb03a',PI,0,0,1],['lock','torso',-.24,.4,-.05,.3,.6,.3,'#ff8a2a',PI,PI,.4,1],['lock','torso',.24,.4,-.05,.3,.6,.3,'#ff8a2a',PI,0,-.4,1],['ring','fx',0,1.1,0,1.3,1,1.3,'#ffd05a',.3,0,0,1]]});

// ---------- pixel sprite -> extruded voxel figure (used for classic heroes in cutscenes) ----------
const vox={};
function voxel(id,rows,pal){if(vox[id])return vox[id];const parts=[],h=rows.length,w=Math.max(...rows.map(r=>r.length)),u=2/Math.max(h,w);
  const at=(j,i)=>rows[j]&&rows[j][i]&&rows[j][i]!=='.'&&rows[j][i]!==' '?rows[j][i]:null,ok=c=>c&&(c.length===4||c.length===7)?c:'#888888';
  rows.forEach((r,j)=>[...r].forEach((ch,i)=>{if(!at(j,i))return;let near=9;for(let a=-3;a<=3;a++)for(let b=-3;b<=3;b++)if(!at(j+a,i+b))near=Math.min(near,Math.hypot(a,b));const d=ch==='k'?u*1.6:u*(1.6+Math.min(3,near)*.95);parts.push(['cube','root',(i+.5-w/2)*u,(h-j-.5)*u,0,u,u,d,ok(pal[ch])]);}));
  return vox[id]={parts,rim:'#ffffff',ol:.02,voxel:1};}
// ---------- public api ----------
let R1=null,R2=null,dead=false;
const main=()=>{if(dead)return null;if(!R1){try{R1=Renderer(512);}catch(e){R1=null;}if(!R1)dead=true;}return R1;};
const cine=()=>{if(dead)return null;if(!R2){try{R2=Renderer(1024);}catch(e){R2=null;}}return R2||main();};
const CAM={yaw:.38,pitch:.07,dist:4.5,ty:1.16,fov:.58};
const snaps={},live=new Set();let raf=0,last=0,gap=30,cost=8;
function snap(key,o){const id=key+(o?JSON.stringify(o):'');if(snaps[id])return snaps[id];const r=main(),m=M[key];if(!r||!m)return '';
  if(!r.draw(m,poseOf(m,(o&&o.pose)||'idle',.6),{...CAM,...(m.cam||{}),...(o||{})}))return '';return snaps[id]=r.cv.toDataURL();}
function state(L,now){const c=L.el.classList;let n='idle';if(L.dead&&L.dead())n='down';else if(c.contains('lunge'))n='attack';else if(c.contains('hurt'))n='hurt';else if(L.cast&&now<L.cast)n='cast';
  if(n!==L.n){if(!(L.n==='attack'&&n==='idle'&&now-L.t0<420)){L.n=n;L.t0=now;}}return L.n;}
const DUR={attack:420,hurt:320,cast:1100,down:1,idle:1};
function loop(now){raf=live.size?requestAnimationFrame(loop):0;if(now-last<gap)return;last=now;const r=main();if(!r)return;const w0=performance.now();
  for(const L of live){if(!L.cv.isConnected){live.delete(L);continue;}if(document.hidden||!L.cv.offsetParent)continue;
    const key=L.key(),m=M[key];if(!m)continue;if(L.k0&&L.k0!==key)L.fl=now;L.k0=key;const n=state(L,now),k=Math.min(1,(now-L.t0)/DUR[n]);
    const fl=Math.max(L.fl?Math.max(0,1-(now-L.fl)/500):0,n==='hurt'&&k<.3?.7:0);
    if(!r.draw(m,poseOf(m,n,now/1000+L.ph,k),{...CAM,...(m.cam||{}),...(L.cam||{}),yaw:(L.yaw==null?CAM.yaw:L.yaw)+(L.spin?now/1600:0)},{flash:fl}))continue;
    const s=L.cv.width,c=L.cv.getContext('2d');c.clearRect(0,0,s,s);c.drawImage(r.cv,0,0,s,s);}
  // slow devices: spend at most about a third of the time drawing figures
  cost=cost*.8+(performance.now()-w0)*.2;gap=Math.max(30,Math.min(400,cost*3));}
window.M3={M,has:k=>!!M[k]&&!!main(),ok:()=>!!main(),snap,voxel,poseOf,
  // o:{el,key:()=>modelKey,dead:()=>bool,yaw,cam,spin}
  live(cv,o){const L={cv,el:cv,ph:Math.random()*6,t0:0,n:'',...o};live.add(L);if(!raf)raf=requestAnimationFrame(loop);return L;},
  shot(model,pose,cam,o){const r=cine();if(!r)return null;return r.draw(model,pose,cam,o)?r.cv:null;}};
})();
