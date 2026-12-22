#!/bin/bash
# docker login -u
docker build \
  -f Dockerfile-8.5 \
  -t equalframework/equal:latest \
  -t equalframework/equal:2.0.3 \
  .

# docker push equalframework/equal:latest
# docker push equalframework/equal:2.0.3
