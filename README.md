# WordPress + MySQL on Kubernetes — DevOps Infrastructure Challenge

## Stack
- **Backend**: custom WordPress image (`custom-wordpress/Dockerfile`), built on `wordpress:6-php8.2-apache`
- **Database**: MySQL 8.0
- **Cluster**: Minikube
- **CI/CD**: Jenkins (Docker) → Docker Hub → `kubectl` deploy
- **Reliability improvement**: HorizontalPodAutoscaler (CPU-based) on the WordPress Deployment
- **Probes**: readiness + liveness on both tiers (bonus, layered on top of HPA)

## One-time setup

```bash
# 1. Point local docker CLI at minikube's daemon (optional, only if building locally too)
eval $(minikube docker-env)

# 2. Enable metrics-server (required for HPA to read CPU usage)
minikube addons enable metrics-server

# 3. In Jenkins UI: Manage Jenkins -> Credentials -> add a
#    "Username with password" credential with ID `dockerhub-creds`
#    (your Docker Hub username + an access token, not your account password)

# 4. Edit Jenkinsfile: set DOCKERHUB_USER to your real Docker Hub username
# 5. Edit k8s/04-wordpress.yaml: set image to <your-dockerhub-user>/wp-challenge:latest
#    (Jenkins overwrites the tag on every run anyway, this is just for manual testing)
```

## Running the pipeline
Create a Jenkins Pipeline job pointing at this repo (or paste the Jenkinsfile directly
if not using SCM yet), then **Build Now**. Stages: Checkout → Build → Push → Apply
manifests → Deploy (waits on `kubectl rollout status`).

## Manual deploy (without Jenkins, for local testing)
```bash
cd custom-wordpress
docker build -t <user>/wp-challenge:latest .
docker push <user>/wp-challenge:latest

kubectl apply -f k8s/00-namespace.yaml
kubectl apply -f k8s/01-secret.yaml
kubectl apply -f k8s/02-pvc.yaml
kubectl apply -f k8s/03-mysql.yaml
kubectl apply -f k8s/04-wordpress.yaml
kubectl apply -f k8s/05-hpa.yaml

kubectl get pods -n wp-challenge -w
minikube service wordpress -n wp-challenge   # opens WordPress in browser
```

## Demoing autoscaling
```bash
kubectl get hpa -n wp-challenge -w

# in another terminal, generate load:
kubectl run -n wp-challenge load-gen --image=busybox --restart=Never -it --rm -- \
  /bin/sh -c "while true; do wget -q -O- http://wordpress; done"
```
Watch replica count climb in the first terminal as CPU utilization crosses 50%.

## Intentional failure: broken DB connectivity
This is the scripted failure for the debugging walkthrough. It does **not** crash
the pod — WordPress stays `Running`/`Ready` on its own liveness check (which only
tests PHP, not the DB), so the failure has to be diagnosed the way a real "app is up
but broken" incident would be, not read off a crash log.

```bash
# Break it: point WordPress at a service name that doesn't exist
kubectl set env deployment/wordpress WORDPRESS_DB_HOST=mysql-wrong -n wp-challenge

# Symptom: browser shows "Error establishing a database connection"
# Debug sequence:
kubectl get pods -n wp-challenge                     # pod is Running, not crashing
kubectl logs deployment/wordpress -n wp-challenge     # app-level DB connection errors
kubectl exec -it deploy/wordpress -n wp-challenge -- bash
  nslookup mysql-wrong        # fails to resolve -> confirms DNS/service name issue
  nslookup mysql              # resolves fine -> confirms the real service is healthy
  exit
kubectl get svc -n wp-challenge                       # confirms actual service name is `mysql`

# Fix:
kubectl set env deployment/wordpress WORDPRESS_DB_HOST=mysql -n wp-challenge
kubectl rollout status deployment/wordpress -n wp-challenge
```

## Tradeoffs / what would break at scale
- WordPress uploads live on a **ReadWriteOnce** PVC — only one pod can mount it
  read-write, which caps horizontal scaling of the app tier as configured. Real
  fix: ReadWriteMany storage (NFS/EFS) or move media to S3-compatible object storage.
- MySQL is a single pod with no replication — a real deployment would use a managed
  DB (RDS/Cloud SQL) or a proper HA setup (e.g. Percona XtraDB Cluster) with backups.
- Secrets are applied as plain manifests for the demo; production would use
  Sealed Secrets, External Secrets Operator, or a cloud KMS-backed secret store.
- NodePort is used for simplicity; production would use an Ingress controller with
  TLS termination.
