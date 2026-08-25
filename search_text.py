
import os

file_path = r'c:\xampp\htdocs\actitudinales\public\assets\template\main-f0Mg-34g.js'

try:
    with open(file_path, 'r', encoding='utf-8') as f:
        content = f.read()
        
    # Search for "successfully"
    term = "successfully"
    start = 0
    while True:
        idx = content.find(term, start)
        if idx == -1:
            break
        
        # Print context
        context_start = max(0, idx - 50)
        context_end = min(len(content), idx + 50)
        print(f"Found '{term}' at index {idx}:")
        print(f"...{content[context_start:context_end]}...")
        print("-" * 20)
        
        start = idx + 1

    # Search for "Application"
    term = "Application"
    start = 0
    while True:
        idx = content.find(term, start)
        if idx == -1:
            break
        
        # Print context
        context_start = max(0, idx - 50)
        context_end = min(len(content), idx + 50)
        print(f"Found '{term}' at index {idx}:")
        print(f"...{content[context_start:context_end]}...")
        print("-" * 20)
        
        start = idx + 1
        
except Exception as e:
    print(f"Error: {e}")
