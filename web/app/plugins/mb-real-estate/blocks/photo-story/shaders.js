// The map keeps the time a point is built in red, the depth in green and the water in blue.
const HEAD = `#version 300 es
precision highp float;
uniform sampler2D photo,map;
uniform vec4 view;// Center and size of the visible part.
uniform vec3 move;// Pointer x, pointer y, relief.
uniform vec2 pixels;
uniform float plan,homes,build,night,time;
const vec3 NAVY=vec3(.059,.106,.176),SILVER=vec3(.79,.824,.863),YELLOW=vec3(1.,.843,.408);
// How far a line is drawn. Every line has its own start, and those on the left begin a little earlier.
float pencil(vec2 p){return plan*1.5-fract(sin(dot(floor(p*500.),vec2(12.99,78.23)))*43758.5)*.6-((p.x-view.x)/view.z+.5)*.3;}
`;

export const PHOTO_VERTEX = `#version 300 es
out vec2 uv;void main(){uv=vec2(gl_VertexID&1,gl_VertexID>>1)*2.;gl_Position=vec4(uv.x*2.-1.,1.-uv.y*2.,0.,1.);}`;

export const PHOTO_FRAGMENT = `${ HEAD }
in vec2 uv;out vec4 color;
void main(){
	vec2 p=view.xy+(uv-.5)*view.zw;
	float depth=texture(map,p).g;
	p=view.xy+(p-view.xy)*(1.-move.z*depth)+move.xy*(depth-.4);
	vec3 m=texture(map,p).rgb;
	float water=m.b,near=smoothstep(.45,1.,p.y);
	vec2 wave=vec2(sin(p.y*(900.-500.*near)+time*1.5+sin(p.x*70.+time*.4)),sin(p.y*500.+p.x*40.-time*1.1))*vec2(.0011,.0008)*(.35+near);
	vec3 c=texture(photo,p+wave*water).rgb;
	float light=dot(c,vec3(.3,.59,.11));
	// Evening: everything goes dark except the lamps of the photo itself.
	float land=smoothstep(.37,.42,p.y)*(1.-water);
	float lamp=smoothstep(.42,.8,light)*smoothstep(.06,.24,c.r-c.b)*land;
	vec3 dark=c*mix(vec3(.34,.40,.62),vec3(.30,.31,.56),1.-land);
	c=mix(c,dark+c*lamp*vec3(1.05,.86,.6),night);
	// The drawing: the photo leaves a faint shadow and a grid.
	vec2 px=p*vec2(1920.,1280.),g=abs(fract(px/64.)-.5)*64.;
	vec2 w=fwidth(px);
	float grid=1.-smoothstep(0.,1.4,min((32.-g.x)/w.x,(32.-g.y)/w.y));
	vec3 paper=NAVY*(.9+light*.55)+SILVER*grid*.07;
	// The lines come first, over the photo. Then it fades under them.
	float gone=smoothstep(.3,.95,plan);
	float t=build*1.08-m.r,built=smoothstep(0.,.02,t);
	c=mix(c,paper,gone*(1.-built));
	c=mix(c,vec3(1.,.95,.82),(1.-smoothstep(0.,.04,t))*built*step(build,.995)*mix(.7,.12,water));
	color=vec4(c,1.);
}`;

// Moves a point of the photo to the screen, the reverse of what the photo shader does.
const PLACE = `
vec2 place(vec2 p,float depth){return (((p-move.xy*(depth-.4)-view.xy)/(1.-move.z*depth))/view.zw)*vec2(2.,-2.);}`;

export const LINE_VERTEX = `${ HEAD }${ PLACE }
layout(location=0)in vec4 ends;out float side;out float alpha;
void main(){
	vec4 e=ends*2047.96875/vec4(1920.,1280.,1920.,1280.);
	vec2 middle=(e.xy+e.zw)*.5;vec3 m=textureLod(map,middle,0.).rgb;
	float drawn=smoothstep(0.,.22,pencil(middle));
	alpha=drawn*(1.-smoothstep(0.,.03,build*1.08-m.r))*mix(.5,.95,smoothstep(.02,.35,m.g))*mix(1.,.45,m.b);
	vec2 a=place(e.xy,m.g),b=mix(a,place(e.zw,m.g),drawn);
	vec2 along=(b-a)*pixels,n=normalize(vec2(-along.y,along.x)+1e-6)/pixels;
	side=float(gl_VertexID&1)*2.-1.;
	float width=max(1.,pixels.y/900.)*(1.1+.5*m.g)+1.;
	gl_Position=vec4(mix(a,b,float(gl_VertexID>>1))+n*side*width,0.,1.);
	side*=width;
	if(alpha<.01)gl_Position=vec4(2.,2.,2.,1.);
}`;

export const LINE_FRAGMENT = `${ HEAD }
in float side;in float alpha;out vec4 color;
void main(){color=vec4(SILVER,alpha*(1.-smoothstep(max(1.,pixels.y/900.)*.7,max(1.,pixels.y/900.)*.7+1.,abs(side))));}`;

// A home for sale: a dot falls on the roof and sends rings. All its sizes are in pixels of the photo.
export const HOME_VERTEX = `${ HEAD }${ PLACE }
uniform float scale;
layout(location=0)in vec4 home;out vec2 at;out float on;out float ring;out float unit;
void main(){
	vec2 p=home.xy/vec2(1920.,1280.);float size=home.z*scale;
	on=smoothstep(home.w*.08,home.w*.08+.14,homes)*(1.-smoothstep(.1,.5,build));
	ring=fract(time*.4+home.w*.37);
	unit=view.w*1280./pixels.y/size;
	at=(vec2(gl_VertexID&1,gl_VertexID>>1)*2.-1.)*46.;
	vec2 shift=at*size-vec2(0.,(1.-on)*40.);
	gl_Position=vec4(place(p,textureLod(map,p,0.).g)+shift/vec2(1920.,1280.)/view.zw*vec2(2.,-2.),0.,1.);
	if(on<.01)gl_Position=vec4(2.,2.,2.,1.);
}`;

export const HOME_FRAGMENT = `${ HEAD }
in vec2 at;in float on;in float ring;in float unit;out vec4 color;
void main(){
	float far=length(at*vec2(1.,1.8)),near=length(at);
	float wave=(1.-smoothstep(1.3,1.3+unit*1.5,abs(far-8.-ring*34.)))*(1.-ring)*step(.98,on);
	color=vec4(YELLOW,wave);
	color=mix(color,vec4(NAVY,1.),1.-smoothstep(12.,12.+unit*1.5,near));
	color=mix(color,vec4(YELLOW,1.),1.-smoothstep(8.,8.+unit*1.5,near));
	color.a*=on;
}`;

export const LIGHT_VERTEX = `${ HEAD }${ PLACE }
layout(location=0)in vec4 light;layout(location=1)in vec4 tint;out vec2 at;out vec2 core;out vec3 glow;
void main(){
	vec2 p=light.xy*2047.96875/vec2(1920.,1280.),size=light.zw*2047.96875;
	float depth=textureLod(map,p,0.).g,r=fract(sin(dot(light.xy,vec2(127.1,311.7)))*4375.5);
	float on=tint.a>0.?night*tint.a:smoothstep(r*.8,r*.8+.12,night);
	glow=(tint.a>0.?tint.rgb:mix(vec3(1.,.70,.34),vec3(1.,.88,.62),fract(r*9.)))*on*(tint.a>0.?1.:.55+.45*fract(r*31.));
	vec2 reach=size*.5+max(size.y,3.)*1.5;
	at=(vec2(gl_VertexID&1,gl_VertexID>>1)*2.-1.)*reach;core=size*.5;
	gl_Position=vec4(place(p,depth)+at/vec2(1920.,1280.)/view.zw*vec2(2.,-2.),0.,1.);
	if(on<.01)gl_Position=vec4(2.,2.,2.,1.);
}`;

export const LIGHT_FRAGMENT = `${ HEAD }
in vec2 at;in vec2 core;in vec3 glow;out vec4 color;
void main(){vec2 d=max(abs(at)-core,0.);float far=length(d)/(max(core.y*2.,3.)*1.5);
color=vec4(glow*((1.-smoothstep(0.,.22,far))*.8+pow(max(0.,1.-far),3.)*.3),1.);}`;
