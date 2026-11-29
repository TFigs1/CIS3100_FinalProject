FROM python:3.12-slim AS builder
WORKDIR /build
COPY requirements.txt .
RUN pip wheel --no-cache-dir --wheel-dir /wheels -r requirements.txt

FROM python:3.12-slim
RUN groupadd -g 10001 studio && useradd -u 10001 -g studio -M studio \
    && mkdir -p /app/storage/uploads /app/storage/previews && chown -R studio:studio /app
COPY --from=builder /wheels /wheels
COPY requirements.txt /tmp/requirements.txt
RUN pip install --no-cache-dir --no-index --find-links=/wheels -r /tmp/requirements.txt \
    && rm -rf /wheels
WORKDIR /app
COPY worker.py file_processing.py vertex.py search_server.py test_worker.py previews.py test_previews.py test_search_server.py cloud_events.py cloud_service.py test_cloud_events.py ./
USER 10001:10001
CMD ["python", "-u", "worker.py"]
