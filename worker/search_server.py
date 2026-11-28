"""Internal-only query embedding endpoint for the local Docker network."""
import base64
import json
from http.server import BaseHTTPRequestHandler, HTTPServer
from threading import Thread

MAX_REFERENCE_BYTES = 20 * 1024 * 1024
# Base64 expands input by roughly one-third; allow space for the JSON envelope.
MAX_QUERY_BYTES = 4 * ((MAX_REFERENCE_BYTES + 2) // 3) + 4096


def decode_reference_image(encoded):
    if not isinstance(encoded, str) or len(encoded) > MAX_QUERY_BYTES:
        raise ValueError('Invalid image size')
    data = base64.b64decode(encoded, validate=True)
    if not 0 < len(data) <= MAX_REFERENCE_BYTES:
        raise ValueError('Invalid image size')
    return data


def embed_query(query, processor_factory):
    """Validate and embed a query for both local and authenticated Cloud Run routes."""
    if not isinstance(query, dict):
        return 400, {'error': 'Invalid query'}
    mode, text = query.get('mode'), query.get('text', '')
    if not isinstance(text, str) or len(text) > 1000:
        return 400, {'error': 'Invalid query text'}
    if mode == 'text' and text.strip():
        vector = processor_factory().text_embedding(text, query=True)
    elif mode == 'crossmodal' and text.strip():
        vector = processor_factory().multimodal_embedding(text=text)
    elif mode == 'image' and isinstance(query.get('image'), str):
        try:
            data = decode_reference_image(query['image'])
        except ValueError:
            return 400, {'error': 'Invalid image size'}
        vector = processor_factory().multimodal_embedding(image=data)
    else:
        return 400, {'error': 'Invalid query'}
    return 200, {'vector': json.loads(vector)}


def start_search_server():
    from vertex import VertexProcessor

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            return  # Do not log query data.

        def send_json(self, status, result):
            body = json.dumps(result).encode('utf-8')
            self.send_response(status)
            self.send_header('Content-Type', 'application/json')
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def do_POST(self):
            if self.path != '/embed':
                return self.send_json(404, {'error': 'Not found'})
            try:
                length = int(self.headers.get('Content-Length', '0'))
                if not 0 < length <= MAX_QUERY_BYTES:
                    return self.send_json(400, {'error': 'Invalid query size'})
                query = json.loads(self.rfile.read(length))
                status, result = embed_query(query, VertexProcessor)
                self.send_json(status, result)
            except Exception as exc:
                print(f'Query embedding failed ({type(exc).__name__})', flush=True)
                self.send_json(503, {'error': 'Embedding service unavailable'})

    server = HTTPServer(('0.0.0.0', 8090), Handler)
    Thread(target=server.serve_forever, daemon=True).start()
