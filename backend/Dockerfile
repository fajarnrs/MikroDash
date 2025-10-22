# Use official Go image
FROM golang:1.21-alpine AS builder

# Install build dependencies
RUN apk add --no-cache git

# Set working directory
WORKDIR /app

# Copy go mod files
COPY go.mod go.sum ./

# Download dependencies
RUN go mod download

# Copy source code
COPY . .

# Build the application
RUN CGO_ENABLED=0 GOOS=linux go build -a -installsuffix cgo -o mikrodash-api cmd/api/main.go

# Final stage
FROM alpine:latest

# Install runtime dependencies
RUN apk --no-cache add ca-certificates python3 py3-pip curl

# Create user for application
RUN adduser -D -s /bin/sh mikrodash

# Set working directory
WORKDIR /app

# Copy binary from builder stage
COPY --from=builder /app/mikrodash-api .

# Create scripts directory and setup Python environment
RUN mkdir -p /opt/scripts
WORKDIR /opt/scripts

# Install Python dependencies
RUN python3 -m venv venv && \
    . venv/bin/activate && \
    pip install routeros-api pycryptodome requests

# Switch back to app directory
WORKDIR /app

# Change ownership
RUN chown -R mikrodash:mikrodash /app /opt/scripts

# Switch to non-root user
USER mikrodash

# Expose port
EXPOSE 8081

# Health check
HEALTHCHECK --interval=30s --timeout=10s --start-period=30s --retries=3 \
    CMD curl -f http://localhost:8081/health || exit 1

# Run the application
CMD ["./mikrodash-api"]