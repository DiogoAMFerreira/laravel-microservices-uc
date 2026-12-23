# Shared by the Vite apps (admin and ambassador)
FROM node:24-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
ARG VITE_CHECKOUT_URL=http://localhost:5000
# Empty: call the API on the same host the page was loaded from
ENV VITE_API_URL="" VITE_CHECKOUT_URL=$VITE_CHECKOUT_URL
RUN npm run build

FROM nginx:alpine
COPY --from=build /app/build /usr/share/nginx/html
# Unknown paths go to index.html, for client-side routing
RUN printf 'server {\n  listen 80;\n  root /usr/share/nginx/html;\n  location / { try_files $uri $uri/ /index.html; }\n}\n' > /etc/nginx/conf.d/default.conf
