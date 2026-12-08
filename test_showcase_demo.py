
"""StudioVault Showcase: full localhost test using only the isolated demo stack."""
import argparse, base64, hashlib, hmac, http.cookiejar, json, re, struct, subprocess, time
from pathlib import Path
from urllib.error import HTTPError
from urllib.parse import urlencode, urlsplit
from urllib.request import build_opener, HTTPCookieProcessor, Request

ROOT=Path(__file__).resolve().parent
STACK=['docker','compose','-f','compose.showcase-demo.yaml']
BASE='http://127.0.0.1:18081/'
PASSWORD='Demo-only!7584'
SECRET='JBSWY3DPEHPK3PXP'
USERNAMES=['creator','buyer','other','decline']
ASSET='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'
OTHER='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'
JPG=base64.b64decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAAQABADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDgqKKK8Q/Dz//Z')

def run(args, data=None):
    p=subprocess.run(args, cwd=ROOT, input=data, capture_output=True, check=False)
    if p.returncode:
        raise RuntimeError(p.stderr.decode(errors='replace'))
    return p.stdout

def sql(source):
    return run(STACK+['exec','-T','db','psql','-qAt','-v','ON_ERROR_STOP=1','-U','studio_demo','-d','studio_demo'],
               source.encode()).decode(errors='replace').strip()

def client():
    return build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar()))

def req(c, path, fields=None):
    url=BASE+path
    try:
        r=c.open(Request(url,data=None if fields is None else urlencode(fields).encode()),timeout=15)
    except HTTPError as e:
        r=e
    with r:
        return r.status,r.read(),r.headers,urlsplit(r.geturl()).path

def page(c,path,fields=None,status=200):
    code,body,headers,last=req(c,path,fields)
    assert code==status,(path,code,body[:250])
    return body.decode('utf-8',errors='replace')

def csrf(html):
    return re.search(r'name="csrf" value="([a-f0-9]+)"',html).group(1)

def pin():
    key=base64.b32decode(SECRET)
    h=hmac.new(key,struct.pack('>Q',int(time.time())//30),hashlib.sha1).digest()
    o=h[-1]&15
    return str((int.from_bytes(h[o:o+4],'big')&0x7fffffff)%1000000).zfill(6)

def login(user):
    c=client()
    h=page(c,'login.php')
    code,_,_,last=req(c,'login.php',dict(email=user+'@example.test',password=PASSWORD,csrf=csrf(h)))
    assert code==200 and last.endswith('/verify_2fa.php'), f'Password must lead to 2FA, not the workspace: {user}: {code} {last}'
    verify=page(c,'verify_2fa.php')
    code,_,_,last=req(c,'verify_2fa.php',dict(pin=pin(),csrf=csrf(verify)))
    expected='/showcase.php' if user == 'buyer' else '/dashboard.php'
    assert code==200 and last==expected,(user,code,last)
    return c

def seed():
    assert sql('select current_database();')=='studio_demo'
    assert sql('select count(*) from users;')=='0', 'Start a fresh disposable demo database before testing.'
    sha=run(STACK+['exec','-T','web','php','-r',f'echo password_hash("{PASSWORD}", PASSWORD_DEFAULT);']).decode().strip()
    data=('BEGIN;\n' + ''.join(
        f"INSERT INTO users(userid,firstname,lastname,email,password,emailverified,totpsecret) VALUES ({i}, '{u}', 'PrivateName', '{u}@example.test', '{sha}', 1, '{SECRET}');\n"
        for i,u in enumerate(USERNAMES,1)
    ) + "UPDATE users SET studio_preference='buyer' WHERE userid=2;\nCOMMIT;\n")
    for asset,owner,object_key in [(ASSET,1,'creator-test'),(OTHER,3,'other-test')]:
        data += (
            f"""INSERT INTO assets(id,owner_id,original_name,mime_type,size_bytes,object_key,status,metadata)
            VALUES ('{asset}',{owner},'Private original name.jpg','image/jpeg',100,'{object_key}','ready','{{"preview":{{"available":true}}}}');\n"""
        )
        run(STACK+['exec','-T','web','sh','-c',f'cat > /app/showcase-demo-previews/{asset}.jpg'],JPG)
    sql(data)

def main():
    assert page(client(),'health')=='ok'
    seed()
    guest=client()
    assert req(guest,'')[3]=='/showcase.php'
    assert 'No public works yet' in page(guest,'showcase.php')
    assert req(guest,'showcase_manage.php')[3].endswith('/login.php')
    print('PASS: anonymous gallery starts empty; owner workspace requires sign-in.')
    creator,buyer,other,second=[login(u) for u in USERNAMES]
    assert req(buyer,'dashboard.php')[3]=='/dashboard.php'
    assert req(creator,'showcase.php')[3]=='/showcase.php'
    profile=page(buyer,'profile.php')
    assert re.search(r'<option value="buyer"\s+selected>',profile)
    preference_fields={'csrf':csrf(profile),'action':'preference'}
    page(buyer,'profile.php',{**preference_fields,'studio_preference':'artist'})
    assert req(buyer,'')[3]=='/dashboard.php'
    page(buyer,'profile.php',{**preference_fields,'studio_preference':'buyer'})
    assert req(buyer,'')[3]=='/showcase.php'
    assert 'What brings you to StudioVault?' in page(guest,'register.php')
    print('PASS: four demo accounts authenticated through real password + TOTP flow.')
    c=csrf(page(creator,'showcase_manage.php'))
    o=csrf(page(other,'showcase_manage.php'))
    assert 'Showcase visibility' in page(creator,'asset.php?id='+ASSET)
    page(other,'showcase_manage.php?asset='+ASSET,status=404)
    boundary='showcase-test-boundary'
    fields={'csrf':c,'prepare_showcase':'yes'}
    form=b''.join(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
                  for key,value in fields.items())
    form+=f'--{boundary}\r\nContent-Disposition: form-data; name="asset"; filename="New work.jpg"\r\nContent-Type: image/jpeg\r\n\r\n'.encode()
    form+=JPG+f'\r\n--{boundary}--\r\n'.encode()
    with creator.open(Request(BASE+'upload.php',data=form,headers={
        'Accept':'application/json','Content-Type':f'multipart/form-data; boundary={boundary}'
    }),timeout=15) as response:
        uploaded=json.load(response)
        assert response.status==201 and uploaded['ok']
    assert 'Your image is processing' in page(creator,uploaded['showcase_url'].split('#')[0])
    assert 'New work' not in page(guest,'showcase.php')
    base=dict(action='publish',asset=ASSET,title='Demo sea-glass study',creator_label='Sample Studio',
              description='An abstract green study for the gallery demo.',accepts_inquiries='yes')
    assert 'explicitly confirm public sharing' in page(creator,'showcase_manage.php',{**base,'csrf':c})
    page(creator,'showcase_manage.php',{**base,'public_consent':'yes','csrf':'invalid'},403)
    assert 'Only an eligible image' in page(other,'showcase_manage.php',{**base,'public_consent':'yes','csrf':o})
    h=page(creator,'showcase_manage.php',{**base,'public_consent':'yes','csrf':c})
    assert 'Published to the public Showcase.' in h
    lid=re.search(r'showcase[.]php[?]work=([a-f0-9-]{36})',h).group(1)
    public='showcase.php?work='+lid
    photo='showcase_photo.php?work='+lid
    h=page(guest,'showcase.php')+page(guest,public)
    assert 'Sample Studio' in h and 'Demo sea-glass study' in h and 'Sign in to request' in h
    assert all(x not in h for x in ['Private original name','PrivateName','@example.test',ASSET])
    code,body,headers,_=req(guest,photo)
    assert code==200 and headers['Content-Type']=='image/jpeg' and headers['Cache-Control']=='no-store' and body==JPG
    assert req(guest,'download.php?id='+ASSET)[3].endswith('/login.php')
    assert req(guest,'showcase_photo.php?work='+ASSET)[0]==404
    assert req(guest,public,{'brief':'Guest must sign in'})[3].endswith('/login.php')
    assert 'Demo sea-glass study' in page(guest,'showcase.php?q=SEA-GLASS')
    assert 'No public works or projects match' in page(guest,'showcase.php?q=PrivateName')
    print('PASS: consent and ownership enforced; guest sees preview only, not original or personal details.')
    assert 'cannot receive' in page(creator,public,{'csrf':c,'brief':'Owner cannot request own service.'})
    b=csrf(page(buyer,public)); b2=csrf(page(second,public))
    assert 'Enter a project brief' in page(buyer,public,{'csrf':b,'brief':'x'*1501})
    assert 'Inquiry sent to the creator' in page(buyer,public,{'csrf':b,'brief':'A requested custom sea-green bowl.'})
    assert 'cannot receive' in page(buyer,public,{'csrf':b,'brief':'Duplicate request.'})
    assert 'Inquiry sent to the creator' in page(second,public,{'csrf':b2,'brief':'A requested custom cobalt vase.'})
    print('PASS: verified members can submit a valid inquiry; guest, owner and duplicate submissions blocked.')
    inbox=page(creator,'showcase_manage.php')
    ids=re.findall(r'name="inquiry" type="hidden" value="([a-f0-9-]{36})"',inbox)
    assert len(ids)==2 and inbox.index('cobalt vase')<inbox.index('sea-green bowl')
    assert 'sea-green bowl' not in page(other,'showcase_manage.php')
    assert 'sea-green bowl' not in page(guest,public)
    assert 'could not be completed' in page(other,'showcase_manage.php',{'csrf':o,'action':'accept','inquiry':ids[1]})
    assert 'Inquiry declined' in page(creator,'showcase_manage.php',{'csrf':c,'action':'decline','inquiry':ids[0]})
    reply='I can make that bowl; thank you for the brief.'
    accepted={'csrf':c,'action':'accept','inquiry':ids[1],'response':reply}
    v=page(creator,'showcase_manage.php',accepted)
    assert 'new private commission project' in v
    pid=re.search(r'project_detail[.]php[?]id=(\d+)',v).group(1)
    assert 'Commission: Demo sea-glass study' in page(creator,'project_detail.php?id='+pid)
    assert 'Commission: Demo sea-glass study' not in page(buyer,'projects.php')
    assert reply in page(buyer,'showcase_manage.php')
    assert 'Declined' in page(second,'showcase_manage.php') and reply not in page(second,'showcase_manage.php')
    assert reply not in page(guest,public)
    assert 'could not be completed' in page(creator,'showcase_manage.php',accepted)
    assert sql('SELECT count(*) FROM projects;')=='1'
    private_project='project_detail.php?id='+pid
    project_fields={'csrf':c,'id':pid,'action':'publish','public_title':'Public commissions',
                    'public_description':'Selected studio projects','project_public':'yes'}
    assert 'Project unavailable' in page(other,'project.php',{**project_fields,'csrf':o},status=404)
    html=page(creator,'project.php',project_fields)
    project_link=re.search(r'showcase[.]php[?]project=([a-f0-9-]{36})',html).group(0)
    assert 'Public commissions' in page(guest,'showcase.php?q=public+commissions')
    assert 'Commission: Demo sea-glass study' not in page(guest,project_link)
    page(creator,'asset_action.php',{'csrf':c,'id':ASSET,'action':'assign','project_id':pid})
    assert 'Demo sea-glass study' in page(guest,project_link)
    page(creator,'project.php',{'csrf':c,'action':'unpublish','id':pid})
    page(guest,project_link,status=404)
    assert 'Demo sea-glass study' in page(guest,public)
    create_fields={**project_fields,'action':'create','name':'Private working name','client':'Private customer'}
    html=page(creator,'project.php',create_fields)
    project_link=re.search(r'showcase[.]php[?]project=([a-f0-9-]{36})',html).group(0)
    assert 'Private customer' not in page(guest,project_link)
    assert req(buyer,private_project)[0]==404
    new_id=sql("SELECT id FROM projects WHERE name='Private working name';")
    page(creator,'project.php',{'csrf':c,'action':'unpublish','id':new_id})
    print('PASS: request/reply remains private; accept creates one private project, decline creates none.')
    assert 'Unpublished' in page(creator,'showcase_manage.php',{'csrf':c,'action':'unpublish','listing':lid})
    assert 'No public works yet' in page(guest,'showcase.php')
    assert req(guest,photo)[0]==404, 'Preview must stop being public when unpublished.'
    page(guest,public,status=404)
    assert reply in page(buyer,'showcase_manage.php')
    print('PASS: unpublish revokes page and preview without losing private inquiry history.')
    print('PASS: Showcase checks completed on isolated localhost HTTP. No cloud services were used.')

def seed_demo():
    assert page(client(),'health')=='ok'
    seed()
    creator=login('creator')
    h=page(creator,'showcase_manage.php',{
        'csrf':csrf(page(creator,'showcase_manage.php')), 'action':'publish', 'asset':ASSET,
        'title':'Sea-glass study', 'creator_label':'Sample Studio',
        'description':'A synthetic color study for this localhost-only demo.',
        'accepts_inquiries':'yes', 'public_consent':'yes',
    })
    assert 'Published to the public Showcase.' in h
    lid=re.search(r'showcase[.]php[?]work=([a-f0-9-]{36})',h).group(1)
    buyer=login('buyer')
    public='showcase.php?work='+lid
    sent=page(buyer,public,{'csrf':csrf(page(buyer,public)), 'brief':'Could you make a sea-green bowl as a graduation gift?'})
    assert 'Inquiry sent to the creator' in sent
    print('Seeded one fictional public listing and pending commission. Open http://127.0.0.1:18081/showcase.php')

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--seed-demo',action='store_true',help='Populate the empty isolated database with a portfolio and one pending request.')
    args=parser.parse_args()
    seed_demo() if args.seed_demo else main()
