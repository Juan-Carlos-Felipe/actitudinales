
import os

file_path = r'c:/xampp/htdocs/actitudinales/public/assets/template/main-f0Mg-34g.js'

if os.path.exists(file_path):
    with open(file_path, 'r', encoding='utf-8') as f:
        content = f.read()
    
    if "Aplicación de Admin inicializada exitosamente" in content:
        print("Translation FOUND: Aplicación de Admin inicializada exitosamente")
    elif "Admin App initialized successfully" in content:
        print("Original string FOUND: Admin App initialized successfully")
    else:
        print("Neither string found!")
        # Search for partial "initialized successfully"
        idx = content.find("initialized successfully")
        if idx != -1:
            print(f"Found 'initialized successfully' at {idx}: ...{content[idx-50:idx+50]}...")
        
        idx_es = content.find("inicializada exitosamente")
        if idx_es != -1:
            print(f"Found 'inicializada exitosamente' at {idx_es}: ...{content[idx_es-50:idx_es+50]}...")

