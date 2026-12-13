# The pattern of Keycloak's container guide ("Installing additional RPM packages"): the image has no
# HTTP client, and the health check needs one to ask for readiness over TLS. curl is installed into a
# root filesystem on UBI 9 and copied over; the build stage is not part of the image that runs.
FROM registry.access.redhat.com/ubi9:9.8 AS ubi-micro-build
RUN mkdir -p /mnt/rootfs
RUN dnf install --installroot /mnt/rootfs curl --releasever 9 --setopt install_weak_deps=false --nodocs -y && \
    dnf --installroot /mnt/rootfs clean all && \
    rpm --root /mnt/rootfs -e --nodeps setup

# The newest stable release when this was written; `kc.sh build` bakes the database vendor and the health
# endpoints into the image, so the service starts with `start --optimized` and does not rebuild at every start.
FROM quay.io/keycloak/keycloak:26.8.2
COPY --from=ubi-micro-build /mnt/rootfs /
RUN /opt/keycloak/bin/kc.sh build --db=postgres --health-enabled=true
