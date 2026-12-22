#!/usr/bin/env bash
# Forward Grafana, Prometheus and Tempo from the observability namespace.
# Runs in the foreground; Ctrl-C stops all port-forwards.
set -euo pipefail

namespace="${OBS_NAMESPACE:-observability}"
grafana_port="${OBS_GRAFANA_PORT:-3000}"
prometheus_port="${OBS_PROMETHEUS_PORT:-9090}"
tempo_port="${OBS_TEMPO_PORT:-3200}"

pids=()
cleanup() {
  trap - EXIT INT TERM
  for pid in "${pids[@]:-}"; do
    kill "$pid" 2>/dev/null || true
  done
  wait 2>/dev/null || true
}
trap cleanup EXIT
trap 'exit 0' INT TERM

kubectl port-forward -n "$namespace" svc/obs-grafana "${grafana_port}:80" >/dev/null &
pids+=("$!")

kubectl port-forward -n "$namespace" svc/obs-kube-prometheus-stack-prometheus "${prometheus_port}:9090" >/dev/null &
pids+=("$!")

kubectl port-forward -n "$namespace" svc/tempo "${tempo_port}:3200" >/dev/null &
pids+=("$!")

echo "Grafana:    http://localhost:${grafana_port}"
echo "Prometheus: http://localhost:${prometheus_port}"
echo "Tempo:      http://localhost:${tempo_port}"
echo "Press Ctrl-C to stop port-forwards."

while :; do
  for pid in "${pids[@]}"; do
    if ! kill -0 "$pid" 2>/dev/null; then
      echo "A port-forward stopped; exiting." >&2
      exit 1
    fi
  done
  sleep 1
done
