# syntax=docker/dockerfile:1
#
# Development image for the React/Vite frontend.
#
# Mirrors the `development` stage of frontend/Dockerfile. Dependencies are
# installed into the image at build time so that the container does not depend
# on an anonymous volume for node_modules (which is what Compose uses). Tilt
# streams source changes into /app and Vite serves them over HMR.

FROM node:22-alpine AS development

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

# The container runs as the unprivileged node user (uid 1000), so Vite must be
# able to write its dependency cache under node_modules.
RUN chown -R node:node /app

EXPOSE 5173

CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0"]
