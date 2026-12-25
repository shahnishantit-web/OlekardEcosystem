# Infrastructure Review

- **OPS-01 High:** Compose Admin build context conflicts with Dockerfile COPY paths; image build was not attempted because Docker daemon access was unavailable.
- **OPS-02 Medium risk:** `docker-compose.yml:7` defaults DB password to known `secret` when `DB_PASSWORD` is unset. Production expansion unknown; fail closed and verify managed secret wiring.
- Host PHPUnit config does not use the isolated DB declared in test Compose.
- AWS, IAM, network, backups/restores, image digests, runtime, logs/metrics/traces and rollback were not accessed. Existing deployment docs are not operational evidence. Nested Admin workflow is outside root Actions discovery.

