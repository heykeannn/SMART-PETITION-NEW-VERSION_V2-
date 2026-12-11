"""Loopback-only test servers; no application logic changes or external mail relay."""
import json, os, pathlib, socketserver, subprocess, sys, threading
task = pathlib.Path(sys.argv[1]).resolve()
env = json.loads((task/'env.json').read_text())
assert env['APP_ENV']=='test' and env['DB_DATABASE'].startswith('evsu_phase11_test_')
assert env['SMTP_HOST']=='127.0.0.1' and env['SMTP_USERNAME']==''
class Sink(socketserver.StreamRequestHandler):
    def handle(self):
        self.wfile.write(b'220 synthetic sink\r\n')
        while line := self.rfile.readline():
            command=line.decode(errors='replace').strip().upper()
            if command.startswith('DATA'):
                self.wfile.write(b'354 send data\r\n'); data=[]
                while (line:=self.rfile.readline()) and line!=b'.\r\n': data.append(line)
                with (task/'evidence/mail-sink.log').open('ab') as f:f.write(b''.join(data)+b'\n')
                self.wfile.write(b'250 captured locally\r\n')
            elif command.startswith('QUIT'):self.wfile.write(b'221 bye\r\n');break
            else:self.wfile.write(b'250 OK\r\n')
sink=socketserver.ThreadingTCPServer(('127.0.0.1',8113),Sink)
threading.Thread(target=sink.serve_forever,daemon=True).start()
root=pathlib.Path(__file__).resolve().parents[1]; children=[]
try:
    for port,release in [(8111,'1'),(8112,'0')]:
        settings={**os.environ,**env,'APP_URL':f'http://127.0.0.1:{port}','PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION':release}
        log=(task/f'http-{port}.log').open('wb')
        children.append(subprocess.Popen(['/opt/lampp/bin/php','-d',f'session.save_path={task}/sessions','-d',f'upload_tmp_dir={task}/tmp','-d','sendmail_path=/bin/false','-S',f'127.0.0.1:{port}','-t',str(root),str(root/'tools/dev_router.php')],cwd=root,env=settings,stdout=log,stderr=log))
    print('Isolated HTTP servers 8111/8112 and no-relay SMTP sink 8113 ready',flush=True)
    for child in children:child.wait()
finally:
    for child in children:child.terminate()
    sink.shutdown()
