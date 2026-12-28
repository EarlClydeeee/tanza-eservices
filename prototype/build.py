import re,base64,glob,os
r=lambda p:open(p,encoding='utf8').read()
data,app,css=r('data.js'),r('app.js'),r('src.css')
names=set(re.findall(r"ic\('([a-z0-9-]+)'\)",app))|set(re.findall(r"^s\('[^']+',(?:'[^']*'|\"[^\"]*\"),'[^']+','([a-z0-9-]+)'",data,re.M))
names|=set('layout-dashboard inbox credit-card calendar id-card folder bell settings users megaphone menu smartphone landmark store'.split())
sy=''
for n in sorted(names):
    p=f'node_modules/lucide-static/icons/{n}.svg'
    if not os.path.exists(p): print('MISSING ICON',n);continue
    inner=re.search(r'<svg[^>]*>(.*)</svg>',r(p),re.S).group(1)
    sy+=f'<symbol id="i-{n}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'+re.sub(r'\s+',' ',inner).strip()+'</symbol>'
ff=''
for fam,d in(('Gabarito Variable','gabarito'),('Atkinson Hyperlegible Next Variable','atkinson-hyperlegible-next')):
    for sub,ur in(('latin-ext','U+0100-02BA,U+1E00-1E9F,U+20A0-20C0'),('latin','U+0000-00FF,U+2000-206F,U+2122')):
        b=base64.b64encode(open(f'node_modules/@fontsource-variable/{d}/files/{d}-{sub}-wght-normal.woff2','rb').read()).decode()
        ff+=f'@font-face{{font-family:"{fam}";font-weight:200 900;font-display:swap;src:url(data:font/woff2;base64,{b}) format("woff2");unicode-range:{ur}}}\n'
html=f'''<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Tanza e-Services (prototype)</title><meta name="theme-color" content="#0a7a45">
<style>
{css}</style>
<style>/* embedded fonts */
{ff}</style></head><body>
<a class="skip" href="#main">Skip to content</a>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">{sy}</svg>
<div class="proto"><div class="wrap"><p>Prototype with sample data. Not an official website.</p><button data-act="screens">See every screen</button><button data-act="reset">Reset sample data</button></div></div>
<div id="app"></div><div class="toast" role="status"></div>
<dialog id="screens" aria-label="Every screen"><div class="in"><div class="between"><h2>Every screen</h2><button class="btn alt sm" data-act="closedlg">Close</button></div><div class="scr"></div></div></dialog>
<script>
{data}
{app}</script></body></html>'''
open('tanza-e-services.html','w',encoding='utf8').write(html);print(len(html)//1024,'KB',len(names),'icons')
