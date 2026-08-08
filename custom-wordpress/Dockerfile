# Custom WordPress image used for the DevOps Infrastructure Challenge.
# Builds on the official image rather than using it as-is, so that CI/CD
# has a genuine build step (not just `kubectl apply` of a stock image).

FROM wordpress:6-php8.2-apache

LABEL maintainer="devops-challenge"
LABEL description="WordPress backend with a lightweight healthcheck endpoint for k8s probes"

# Drop in a dependency-free healthcheck endpoint for liveness/readiness probes.
COPY healthcheck.php /var/www/html/wp-content/healthcheck.php

# Bump upload size a little past the Apache/PHP default — a small, real,
# defensible customization (WordPress media uploads hit the default limit fast).
RUN { \
    echo "upload_max_filesize = 32M"; \
    echo "post_max_size = 32M"; \
    echo "memory_limit = 256M"; \
    } > /usr/local/etc/php/conf.d/uploads.ini

EXPOSE 80
