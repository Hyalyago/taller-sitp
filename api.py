"""
==========================================================================
MICROSERVICIO EN PYTHON (FLASK) - API SITP BOGOTÁ
==========================================================================
Programa: Análisis y Desarrollo de Software (ADSO)
Archivo: api.py
Descripción:
Servidor en Python que consulta los servicios geográficos de Bogotá 
(IDECA/ArcGIS) para obtener paraderos del SITP según la localidad.
==========================================================================
"""

from flask import Flask, request, jsonify
from flask_cors import CORS
import requests

app = Flask(__name__)
CORS(app)

# URLs de los servicios REST de Bogotá
URL_LOCALIDADES = "https://serviciosgis.catastrobogota.gov.co/arcgis/rest/services/ordenamientoterritorial/localidad/MapServer/0/query"
URL_PARADEROS = "https://serviciosgis.catastrobogota.gov.co/arcgis/rest/services/movilidad/transportepublico/MapServer/5/query"

@app.route('/api/paraderos', methods=['GET'])
def obtener_paraderos():
    localidad = request.args.get('localidad', '').strip().upper()
    
    if not localidad:
        return jsonify({"error": "Debe especificar una localidad válida"}), 400

    headers = {
        "User-Agent": "ADSO-Python-SITP",
        "Accept": "application/json"
    }

    try:
        # 1. Obtener la geometría de la localidad
        params_loc = {
            'where': f"LOCNOMBRE='{localidad}'",
            'outFields': 'LOCNOMBRE,LOCCODIGO',
            'returnGeometry': 'true',
            'outSR': '4326',
            'f': 'geojson'
        }
        
        resp_loc = requests.get(URL_LOCALIDADES, params=params_loc, headers=headers, timeout=15, verify=False)
        datos_loc = resp_loc.json()

        if not datos_loc.get('features'):
            return jsonify({"error": f"No se encontró la localidad '{localidad}'"}), 444

        geometria = datos_loc['features'][0]['geometry']
        rings = []

        if geometria['type'] == 'Polygon':
            rings = geometria['coordinates']
        elif geometria['type'] == 'MultiPolygon':
            for poligono in geometria['coordinates']:
                for anillo in poligono:
                    rings.append(anillo)

        if not rings:
            return jsonify({"error": "No se pudo procesar la geometría de la localidad"}), 500

        # 2. Consulta espacial sobre la capa de paraderos SITP
        geometria_arcgis = {
            'rings': rings,
            'spatialReference': {'wkid': 4326}
        }

        payload_paraderos = {
            'where': '1=1',
            'geometry': requests.compat.json.dumps(geometria_arcgis),
            'geometryType': 'esriGeometryPolygon',
            'inSR': '4326',
            'spatialRel': 'esriSpatialRelIntersects',
            'outFields': 'PSICENEFA,PSINOMBRE,PSIDIRECCI',
            'returnGeometry': 'true',
            'outSR': '4326',
            'returnM': 'false',
            'returnZ': 'false',
            'resultRecordCount': '2000',
            'f': 'geojson'
        }

        resp_paraderos = requests.post(URL_PARADEROS, data=payload_paraderos, headers=headers, timeout=30, verify=False)
        datos_paraderos = resp_paraderos.json()

        paraderos = []
        if datos_paraderos.get('features'):
            for elemento in datos_paraderos['features']:
                props = elemento.get('properties', {})
                geom = elemento.get('geometry', {})
                coords = geom.get('coordinates', [None, None])

                if len(coords) >= 2:
                    paraderos.append({
                        'codigo': props.get('PSICENEFA', 'No disponible'),
                        'nombre': props.get('PSINOMBRE', 'Sin nombre'),
                        'direccion': props.get('PSIDIRECCI', 'Sin dirección'),
                        'longitud': coords[0],
                        'latitud': coords[1]
                    })

        return jsonify({
            "localidad": localidad,
            "total": len(paraderos),
            "paraderos": paraderos
        })

    except Exception as e:
        return jsonify({"error": f"Error procesando la solicitud en Python: {str(e)}"}), 500

if __name__ == '__main__':
    print("Iniciando microservicio de Python en http://127.0.0.1:5000...")
    app.run(host='127.0.0.1', port=5000, debug=True)