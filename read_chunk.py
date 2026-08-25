
import os

file_path = r'c:\xampp\htdocs\actitudinales\public\assets\template\main-f0Mg-34g.js'

try:
    with open(file_path, 'r', encoding='utf-8') as f:
        f.seek(984700)
        content = f.read(200)
        print(content)
except Exception as e:
    print(f"Error: {e}")
