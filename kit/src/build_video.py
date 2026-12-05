# -*- coding: utf-8 -*-
import subprocess, os
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); S = os.path.join(ROOT, 'kit', 'social')
for lg in ('fr', 'en', 'ar'):
    imgs = [f'story-{lg}.jpg'] + [f'f{n}-story-{lg}.jpg' for n in range(1, 10)] + [f'story-{lg}.jpg']
    d, x = 3.0, 0.5; args = ['ffmpeg', '-y', '-loglevel', 'error']
    for i in imgs: args += ['-loop', '1', '-t', str(d + x), '-i', os.path.join(S, i)]
    fc = []; prev = '[0:v]'
    for k in range(1, len(imgs)):
        out = f'[v{k}]'; fc.append(f"{prev}[{k}:v]xfade=transition=fade:duration={x}:offset={k*(d)-x+x*0:.2f}{out}".replace(f"offset={k*d:.2f}", f"offset={k*d:.2f}")); prev = out
    args += ['-filter_complex', ';'.join(fc), '-map', prev, '-r', '25', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '28', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', os.path.join(S, f'video-30s-{lg}.mp4')]
    subprocess.run(args, check=True); print(lg)
