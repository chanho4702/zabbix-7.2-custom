"""배포 zip 두 개를 dist/ 에 만든다.  python make_dist.py
  agentconf_v1.0.zip         모듈 방식 (기본)
  agentconf_legacy_v1.0.zip  5버전 방식 (모듈이 안 될 때)
agentconf/data 안의 결과·로그는 넣지 않는다 (.gitkeep, .htaccess 만). .sh 는 LF 로, 실행 권한을 붙여 넣는다.
"""
import os, sys, zipfile, time
ROOT = os.path.dirname(os.path.abspath(__file__))
VER = '1.0'
DIST = os.path.join(ROOT, 'dist')

def files_under(base, rel):
    for d, _, fs in os.walk(os.path.join(base, rel)):
        for f in sorted(fs):
            p = os.path.join(d, f)
            r = os.path.relpath(p, base).replace(os.sep, '/')
            if r.startswith('agentconf/data/') and f not in ('.gitkeep', '.htaccess'):
                continue
            yield p, r

def add(z, path, arc):
    data = open(path, 'rb').read()
    info = zipfile.ZipInfo(arc, time.localtime(os.path.getmtime(path))[:6])
    info.compress_type = zipfile.ZIP_DEFLATED
    if arc.endswith('.sh'):
        data = data.replace(b'\r\n', b'\n')
        info.external_attr = 0o100755 << 16
    else:
        info.external_attr = 0o100644 << 16
    z.writestr(info, data)

def build(name, items):
    os.makedirs(DIST, exist_ok=True)
    out = os.path.join(DIST, name)
    with zipfile.ZipFile(out, 'w') as z:
        for src, arc in items:
            add(z, src, arc)
    with zipfile.ZipFile(out) as z:
        print(out, len(z.namelist()), 'files')

common = list(files_under(ROOT, 'agentconf')) + [(os.path.join(ROOT, 'README.md'), 'README.md')]
build(f'agentconf_v{VER}.zip', common + [(os.path.join(ROOT, '설치_적용방법.md'), '설치_적용방법.md')])
L = os.path.join(ROOT, 'legacy')
build(f'agentconf_legacy_v{VER}.zip', common
      + [(p, r) for p, r in files_under(L, 'local')]
      + [(os.path.join(L, f), f) for f in ('install_legacy.sh', 'uninstall_legacy.sh')]
      + [(os.path.join(L, '설치_적용방법_5버전방식.md'), '설치_적용방법_5버전방식.md')])
