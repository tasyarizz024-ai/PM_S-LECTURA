pipeline {
    agent any
    options {
        skipDefaultCheckout()
    }
    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }
        stage('Test') {
            steps {
                sh 'find . -name "*.php" -exec php -l {} +'
            }
        }
        stage('Deploy') {
            steps {
                sh 'rsync -av --delete --exclude=".git" --exclude="Jenkinsfile" --exclude="config/koneksi.php" ./ /var/www/project-php/'
            }
        }
    }
}
