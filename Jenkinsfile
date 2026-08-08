pipeline {
    agent any

    environment {
        DOCKERHUB_USER = 'yourdockerhubusername'      // <-- change me
        IMAGE_NAME     = "${DOCKERHUB_USER}/wp-challenge"
        IMAGE_TAG      = "${env.BUILD_NUMBER}"
        NAMESPACE      = 'wp-challenge'
        KUBECONFIG     = '/var/jenkins_home/.kube/config'
    }

    stages {

        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Build Docker Image') {
            steps {
                dir('custom-wordpress') {
                    sh "docker build -t ${IMAGE_NAME}:${IMAGE_TAG} -t ${IMAGE_NAME}:latest ."
                }
            }
        }

        stage('Push to Docker Hub') {
            steps {
                withCredentials([usernamePassword(
                    credentialsId: 'dockerhub-creds',
                    usernameVariable: 'DOCKER_USER',
                    passwordVariable: 'DOCKER_PASS'
                )]) {
                    sh '''
                        echo "$DOCKER_PASS" | docker login -u "$DOCKER_USER" --password-stdin
                        docker push ${IMAGE_NAME}:${IMAGE_TAG}
                        docker push ${IMAGE_NAME}:latest
                    '''
                }
            }
        }

        stage('Apply Base Manifests') {
            steps {
                sh '''
                    kubectl apply -f k8s/00-namespace.yaml
                    kubectl apply -f k8s/01-secret.yaml
                    kubectl apply -f k8s/02-pvc.yaml
                    kubectl apply -f k8s/03-mysql.yaml
                    kubectl apply -f k8s/04-wordpress.yaml
                    kubectl apply -f k8s/05-hpa.yaml
                '''
            }
        }

        stage('Deploy New Image') {
            steps {
                sh '''
                    kubectl set image deployment/wordpress \
                        wordpress=${IMAGE_NAME}:${IMAGE_TAG} \
                        -n ${NAMESPACE}

                    kubectl rollout status deployment/wordpress -n ${NAMESPACE} --timeout=120s
                '''
            }
        }
    }

    post {
        success {
            echo "Deployed ${IMAGE_NAME}:${IMAGE_TAG} to namespace ${NAMESPACE}"
        }
        failure {
            echo "Pipeline failed — rolling back to previous working revision"
            sh "kubectl rollout undo deployment/wordpress -n ${NAMESPACE} || true"
        }
    }
}
