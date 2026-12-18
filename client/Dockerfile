FROM node:22.21.1-bookworm-slim AS build

WORKDIR /app
RUN npm install --global pnpm@11.20.0

COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN HUSKY=0 pnpm install --frozen-lockfile

COPY . .
ARG VITE_API_URL=http://localhost:8000/api
ARG VITE_WEB_URL=http://localhost:8000
ARG VITE_PERMISSION_MANAGEMENT_V2=false
ARG VITE_PERMISSION_NAVIGATION_ENABLED=false
RUN pnpm build

FROM nginx:alpine

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist/ /usr/share/nginx/html/
