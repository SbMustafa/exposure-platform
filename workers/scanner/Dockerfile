FROM python:3.13-slim

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1

WORKDIR /app
COPY requirements.txt requirements-dev.txt ./
ARG DEV=0
RUN pip install --no-cache-dir -r requirements.txt \
    && if [ "$DEV" = "1" ]; then pip install --no-cache-dir -r requirements-dev.txt; fi

COPY scanner ./scanner
COPY tests ./tests

# Unprivileged user, read-only code, nothing kept between jobs.
RUN useradd --system --uid 10001 --no-create-home scanner
USER scanner

CMD ["python", "-m", "scanner.main"]
