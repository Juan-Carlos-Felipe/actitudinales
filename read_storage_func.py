
import os

file_path = r'c:\xampp\htdocs\actitudinales\public\assets\main-f0Mg-34g.js'

try:
    with open(file_path, 'r', encoding='utf-8') as f:
        content = f.read()
        
    term = "initStorageChart"
    idx = content.find(term)
    if idx != -1:
        # Read enough to find the selector
        context = content[idx:idx+1500]
        print(context)
        
except Exception as e:
    print(f"Error: {e}")
