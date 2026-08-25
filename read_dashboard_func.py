import re

file_path = 'public/assets/template/main-f0Mg-34g.js'

with open(file_path, 'r', encoding='utf-8') as f:
    content = f.read()

# Search for loadDashboardData
match = re.search(r"loadDashboardData\s*\(\)\s*\{", content)
if match:
    start = match.start()
    end = min(len(content), start + 1000)
    print(f"Found loadDashboardData at {start}:")
    print(content[start:end])
else:
    print("loadDashboardData not found")
