{{/*
Base name for every object in the release. The chart is installed with the
release name "patient-registration", so object names read
"patient-registration-postgres", "patient-registration-backend", and so on.
*/}}
{{- define "pr.fullname" -}}
{{- if .Values.fullnameOverride -}}
{{- .Values.fullnameOverride | trunc 63 | trimSuffix "-" -}}
{{- else -}}
{{- $name := default .Chart.Name .Values.nameOverride -}}
{{- if contains $name .Release.Name -}}
{{- .Release.Name | trunc 63 | trimSuffix "-" -}}
{{- else -}}
{{- printf "%s-%s" .Release.Name $name | trunc 63 | trimSuffix "-" -}}
{{- end -}}
{{- end -}}
{{- end -}}

{{/*
Labels shared by every object in the release.
*/}}
{{- define "pr.labels" -}}
helm.sh/chart: {{ printf "%s-%s" .Chart.Name .Chart.Version | replace "+" "_" }}
app.kubernetes.io/part-of: patient-registration
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/managed-by: {{ .Release.Service }}
{{- end -}}

{{/*
Name of the Secret and ConfigMap that carry application configuration.
*/}}
{{- define "pr.configName" -}}
{{- printf "%s-config" (include "pr.fullname" .) -}}
{{- end -}}

{{- define "pr.secretName" -}}
{{- printf "%s-secret" (include "pr.fullname" .) -}}
{{- end -}}

{{/*
Holds a .env file with the Laravel application key. Laravel's key:generate
refuses to run when APP_KEY is set as an environment variable, and the image
entrypoint generates a key only when .env has none. Supplying APP_KEY as a
mounted file keeps the entrypoint on its normal path and the key stable.
*/}}
{{- define "pr.envSecretName" -}}
{{- printf "%s-app-env" (include "pr.fullname" .) -}}
{{- end -}}
