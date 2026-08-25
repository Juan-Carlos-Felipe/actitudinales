
import os

file_path = r'c:/xampp/htdocs/actitudinales/public/assets/template/main-f0Mg-34g.js'

with open(file_path, 'r', encoding='utf-8') as f:
    lines = f.readlines()

if len(lines) >= 962:
    for i in range(958, 963):
        print(f"Line {i+1}: {lines[i].rstrip()!r}")
else:
    print(f"File has only {len(lines)} lines.")
