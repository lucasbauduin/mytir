FROM node:26.15.1-alpine

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

EXPOSE 5173

CMD ["sh", "-c", "[ -d node_modules/vite ] || npm ci; exec npm run dev"]
