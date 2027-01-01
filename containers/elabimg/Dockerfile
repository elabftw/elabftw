# Dockerfile for elabftw web container
# nginx custom + php-fpm + elabftw complete production files
# https://github.com/elabftw/elabftw

###############################
# GO BUILDER: CHRONOS/INVOKER #
###############################
# https://hub.docker.com/layers/library/golang/1.27.5-alpine3.25/images/sha256-0ceecdbdaae44af837f745349957ff096887f7e49e34bebe1a3716d33fe72586
FROM golang@sha256:8a75a689dd0c842764e6df05ff6d8a06fd2c2824f3668352f747bef28e6b39fa AS go-builder

# using an explicit default argument for TARGETPLATFORM will override the buildx implicit value
ARG TARGETPLATFORM
ENV TARGETPLATFORM=${TARGETPLATFORM:-linux/amd64}
WORKDIR /app
COPY containers/elabimg/helpers .
# allow building for ARM, disable CGO, target linux, add -s and -w ldflags to remove debug symbols
# export the settings so they apply to both builds
# -trimpath removes local paths from the binaries
# -buildmode=pie makes position-independent executables, which need the musl dynamic loader of the Alpine runtime:
# set it explicitly (-I), or a cross-compiled binary would get the glibc one.
# Without cgo, Go cannot build PIE for 32-bit arm, which keeps a static executable.
RUN case "$TARGETPLATFORM" in \
        linux/arm/v7) ARCH=arm; LOADER= ;; \
        linux/arm64) ARCH=arm64; LOADER=/lib/ld-musl-aarch64.so.1 ;; \
        *) ARCH=amd64; LOADER=/lib/ld-musl-x86_64.so.1 ;; \
    esac \
    && if [ -n "$LOADER" ]; then set -- -buildmode=pie -ldflags="-s -w -I $LOADER"; else set -- -ldflags="-s -w"; fi \
    && export CGO_ENABLED=0 GOOS=linux GOARCH=$ARCH \
    && go build -trimpath "$@" -o invoker invoker.go \
    && go build -trimpath "$@" -o chronos chronos.go

#################
# NGINX BUILDER #
#################
# build nginx with only the bare minimum of features or modules
# https://hub.docker.com/layers/library/alpine/3.25.1/images/sha256-1a661359594e5cb6acc2e7a4197f10dd9aeb44766faca66f25a5a7432b4711b2
FROM alpine@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e AS nginx-builder

ENV NGINX_VERSION=1.30.9
# The build verifies the release signature, then this pinned checksum: update it together with NGINX_VERSION.
# 1.30.7 is signed by Sergey Kandaurov: D6786CE303D9A9022998DC6CC8464D549AF75C0A
ARG NGINX_SHA256=ac9d2bdee6da1f98e12eedf25775048dab2ca2253a4979f54f0402eaaf414039
# pin nginx modules versions
# see https://github.com/google/ngx_brotli/issues/120 for the lack of tags
ENV NGX_BROTLI_COMMIT=53e0fb55f250f48fe80c0ddbf6c0f7103cdbaae1
# Tags can be moved: pin the commit of the v0.39 tag
# https://github.com/openresty/headers-more-nginx-module/tags
ENV HEADERS_MORE_COMMIT=2b1debde426783b8f42246149d3638644a6347cb

# Same hardening as the ImageMagick builder: position-independent code, stack protector, stack clash protection,
# fortified functions that also check dynamically sized buffers (_FORTIFY_SOURCE=3), zero-initialized stack variables,
# format-security checks, and keep the checks the optimizer could remove by assuming there is no undefined behavior
# (null pointers, overflows, aliasing). The linker flags give a PIE with full RELRO and a non-executable stack.
ENV HARDENING_CFLAGS="-fPIE -fstack-protector-strong -fstack-clash-protection -U_FORTIFY_SOURCE -D_FORTIFY_SOURCE=3 -ftrivial-auto-var-init=zero -fno-delete-null-pointer-checks -fno-strict-overflow -fno-strict-aliasing -Wformat -Werror=format-security" \
    HARDENING_LDFLAGS="-pie -Wl,-z,relro,-z,now,-z,noexecstack"

# install dependencies: here we use brotli-dev, newer brotli versions we can remove that and build it
# fortify-headers implements _FORTIFY_SOURCE for musl: without it, the define has no effect
RUN apk add --no-cache git libc-dev fortify-headers pcre2-dev make gcc zlib-dev openssl-dev binutils gnupg cmake brotli-dev

# create a builder user and group
RUN addgroup -S -g 3148 builder && adduser -D -S -G builder -u 3148 builder
RUN mkdir /build && chown builder:builder /build
WORKDIR /build
USER builder

# On aarch64, also sign return addresses, on CPUs with pointer authentication.
RUN if [ "$(uname -m)" = aarch64 ]; then echo '-mbranch-protection=standard'; fi > cflags-arch

# build brotli
RUN git clone https://github.com/google/ngx_brotli \
    && cd ngx_brotli \
    && git checkout "$NGX_BROTLI_COMMIT" \
    && git submodule update --init --recursive \
    && cd deps/brotli \
    && mkdir out \
    && cd out \
    && cmake \
        -DCMAKE_BUILD_TYPE=Release \
        -DBUILD_SHARED_LIBS=OFF \
        -DCMAKE_C_FLAGS="-O2 -flto -funroll-loops -ffunction-sections -fdata-sections $HARDENING_CFLAGS $(cat /build/cflags-arch)" \
        -DCMAKE_CXX_FLAGS="-O2 -flto -funroll-loops -ffunction-sections -fdata-sections $HARDENING_CFLAGS $(cat /build/cflags-arch)" \
        -DCMAKE_EXE_LINKER_FLAGS="-Wl,--gc-sections" \
        .. \
    && cmake --build . --config Release --target brotlienc

RUN git init headers-more-nginx-module \
    && cd headers-more-nginx-module \
    && git remote add origin https://github.com/openresty/headers-more-nginx-module.git \
    && git fetch --depth 1 origin "$HEADERS_MORE_COMMIT" \
    && git checkout --detach FETCH_HEAD

# now start the build
# get nginx source
ADD --chown=builder:builder https://nginx.org/download/nginx-$NGINX_VERSION.tar.gz nginx.tgz
# get nginx signature file
ADD --chown=builder:builder https://nginx.org/download/nginx-$NGINX_VERSION.tar.gz.asc nginx.tgz.asc
# get all developer keys listed at https://nginx.org/en/pgp_keys.html
# nginx_signing.key is only used for packages and repositories
ADD --chown=builder:builder https://nginx.org/keys/arut.key nginx-arut.key
ADD --chown=builder:builder https://nginx.org/keys/pluknet.key nginx-pluknet.key
ADD --chown=builder:builder https://nginx.org/keys/sb.key nginx-sb.key
ADD --chown=builder:builder https://nginx.org/keys/thresh.key nginx-thresh.key
# import them and verify the tarball, then check it against the pinned checksum
RUN gpg --batch --import nginx-arut.key nginx-pluknet.key nginx-sb.key nginx-thresh.key \
    && gpg --batch --verify nginx.tgz.asc nginx.tgz \
    && printf '%s  %s\n' "$NGINX_SHA256" nginx.tgz | sha256sum -c -
# all good now untar and build!
RUN tar xzf nginx.tgz
WORKDIR /build/nginx-$NGINX_VERSION
# Compilation flags, in addition to HARDENING_CFLAGS and HARDENING_LDFLAGS:
# -g0: Disable debugging symbols generation (decreases binary size)
# -O3: Enable aggressive optimization level 3 (improves code execution speed)
# -flto: Enable Link Time Optimization (LTO) (allows cross-source-file optimization), at compile and link time
# nginx only passes --with-ld-opt to the linker: linker flags in --with-cc-opt would be ignored.
# nginx compiles with -Werror, so a new compiler warning stops the build.
# Modules that no configuration file uses are left out, including the gzip filter (brotli is used instead),
# thread pools (aio threads is not used), and the upstream balancing and keepalive modules (no upstream block).
RUN ./configure \
        --prefix=/var/lib/nginx \
        --sbin-path=/usr/sbin/nginx \
        --with-cc-opt="-g0 -O3 -flto $HARDENING_CFLAGS $(cat /build/cflags-arch)" \
        --with-ld-opt="-flto $HARDENING_LDFLAGS" \
        --modules-path=/usr/lib/nginx/modules \
        --conf-path=/etc/nginx/nginx.conf \
        --pid-path=/run/nginx/nginx.pid \
        --error-log-path=/dev/stderr \
        --http-log-path=/dev/stdout \
        --lock-path=/run/nginx/nginx.lock \
        --http-client-body-temp-path=/var/cache/elabftw/nginx/client_body \
        --http-fastcgi-temp-path=/var/cache/elabftw/nginx/fastcgi \
        --http-proxy-temp-path=/var/cache/elabftw/nginx/proxy \
        --with-http_ssl_module \
        --with-http_v2_module \
        --with-http_realip_module \
        --with-http_stub_status_module \
        --add-module=/build/ngx_brotli \
        --add-module=/build/headers-more-nginx-module \
        --without-http_autoindex_module \
        --without-http_browser_module \
        --without-http_charset_module \
        --without-http_empty_gif_module \
        --without-http_geo_module \
        --without-http_grpc_module \
        --without-http_gzip_module \
        --without-http_limit_conn_module \
        --without-http_map_module \
        --without-http_memcached_module \
        --without-http_mirror_module \
        --without-http_referer_module \
        --without-http_scgi_module \
        --without-http_split_clients_module \
        --without-http_ssi_module \
        --without-http_upstream_hash_module \
        --without-http_upstream_ip_hash_module \
        --without-http_upstream_keepalive_module \
        --without-http_upstream_least_conn_module \
        --without-http_upstream_random_module \
        --without-http_upstream_zone_module \
        --without-http_userid_module \
        --without-http_uwsgi_module \
    && make -j$(getconf _NPROCESSORS_ONLN) \
    && strip -s objs/nginx

USER root
RUN make install

#####################
# OPENBABEL BUILDER #
#####################
# https://hub.docker.com/layers/library/alpine/3.25.1/images/sha256-1a661359594e5cb6acc2e7a4197f10dd9aeb44766faca66f25a5a7432b4711b2
FROM alpine@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e AS openbabel-builder

# Version 3.2.1
# https://github.com/openbabel/openbabel/releases/tag/openbabel-3-2-1
ARG OPENBABEL_REF=0e94434fa75c9f61095023e3c12e0d5f2ac035ff

RUN apk add --no-cache \
    build-base \
    cmake \
    git \
    perl

WORKDIR /build/openbabel

RUN git init \
    && git remote add origin https://github.com/openbabel/openbabel.git \
    && git fetch --depth 1 origin "$OPENBABEL_REF" \
    && git checkout --detach FETCH_HEAD


# Open Babel 3.2.1 incorrectly registers the InChI descriptor in static
# builds even when InChI support is disabled.
RUN sed -i \
        '/theInChIFilter.*GetID/d' \
        src/plugin.cpp

RUN cmake -S . -B build \
        -DCMAKE_BUILD_TYPE=Release \
        -DBUILD_SHARED=OFF \
        -DBUILD_MIXED=OFF \
        -DMINIMAL_BUILD=OFF \
        -DENABLE_TESTS=OFF \
        -DBUILD_GUI=OFF \
        -DBUILD_DOCS=OFF \
        -DWITH_INCHI=OFF \
        -DWITH_STATIC_INCHI=OFF \
        -DWITH_STATIC_LIBXML=OFF \
        -DPYTHON_BINDINGS=OFF \
        -DRUN_SWIG=OFF \
    && cmake --build build \
        --target obabel \
        --parallel "$(getconf _NPROCESSORS_ONLN)" \
    && strip -s build/bin/obabel

#######################
# IMAGEMAGICK BUILDER #
#######################
# Keep the builder and runtime on the same Alpine release and architecture.
# https://hub.docker.com/layers/library/alpine/3.25.1/images/sha256-1a661359594e5cb6acc2e7a4197f10dd9aeb44766faca66f25a5a7432b4711b2
FROM alpine@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e AS imagemagick-builder

# Update each version together with its archive checksum.
# https://github.com/ImageMagick/ImageMagick/releases/tag/7.1.2-34
ARG IMAGEMAGICK_VERSION=7.1.2-34
ARG IMAGEMAGICK_SHA256=55fe0ec246245b46c429f9e6bc65294ad4a78a66b88abd9817971ca157856323
# https://pecl.php.net/package/imagick/3.8.1
ARG IMAGICK_VERSION=3.8.1
ARG IMAGICK_SHA256=3a3587c0a524c17d0dad9673a160b90cd776e836838474e173b549ed864352ee

# PIC for shared objects, stack/format/fortify checks, full RELRO and a non-executable stack.
# Also probe large stack allocations, zero-initialize stack variables, check dynamically sized buffers (_FORTIFY_SOURCE=3),
# and keep the checks the optimizer could remove by assuming there is no undefined behavior (null pointers, overflows, aliasing).
ENV CFLAGS="-O2 -g0 -fPIC -fstack-protector-strong -fstack-clash-protection -U_FORTIFY_SOURCE -D_FORTIFY_SOURCE=3 -ftrivial-auto-var-init=zero -fno-delete-null-pointer-checks -fno-strict-overflow -fno-strict-aliasing -Wformat -Werror=format-security" \
    LDFLAGS="-Wl,-z,relro,-z,now,-z,noexecstack,--as-needed"
# With modules enabled, these are the only image parsers compiled and installed.
# Keep this list in sync with policy.xml and MakeThumbnailFactory.
# There is no PDF or PostScript coder: PDF thumbnails are rendered by Poppler, see pdf-thumbnail.
ENV IMAGEMAGICK_CODERS="coders/bmp.la coders/gif.la coders/heic.la coders/jpeg.la coders/png.la coders/svg.la coders/tiff.la coders/webp.la"

# font-dejavu is only a fixture for the runtime smoke test, it is not installed in the image.
RUN apk add --no-cache \
    autoconf build-base curl font-dejavu fontconfig-dev freetype-dev lcms2-dev \
    libheif-dev libjpeg-turbo-dev libpng-dev libraqm-dev librsvg-dev libtool \
    libwebp-dev php84-dev tiff-dev xz-dev zlib-dev

RUN addgroup -S -g 3148 builder && adduser -D -S -G builder -u 3148 builder \
    && mkdir /build && chown builder:builder /build
WORKDIR /build
USER builder

# On aarch64, also sign return addresses, on CPUs with pointer authentication.
# -fcf-protection is not used on x86_64: musl does not enable shadow stacks, and Linux has no user space branch tracking.
RUN if [ "$(uname -m)" = aarch64 ]; then echo '-mbranch-protection=standard'; fi > cflags-arch

RUN curl -fsSL -o imagemagick.tar.xz "https://github.com/ImageMagick/ImageMagick/releases/download/${IMAGEMAGICK_VERSION}/ImageMagick-${IMAGEMAGICK_VERSION}.tar.xz" \
    && curl -fsSL -o imagick.tgz "https://pecl.php.net/get/imagick-${IMAGICK_VERSION}.tgz" \
    && printf '%s  %s\n' "$IMAGEMAGICK_SHA256" imagemagick.tar.xz "$IMAGICK_SHA256" imagick.tgz | sha256sum -c - \
    && tar xf imagemagick.tar.xz \
    && tar xf imagick.tgz

WORKDIR /build/ImageMagick-${IMAGEMAGICK_VERSION}
# ImageMagick loads the policy.xml of every directory of its search path, and the last matching rule wins.
# Remove $XDG_CONFIG_HOME/ImageMagick and $HOME/.config/ImageMagick from that path: a writable home could relax the policy.
RUN test "$(grep -c -E 'GetEnvironmentValue\("(XDG_CONFIG_)?HOME"\)' MagickCore/configure.c)" -eq 2 \
    && sed -i -E 's/GetEnvironmentValue\("(XDG_CONFIG_)?HOME"\)/(char *) NULL/' MagickCore/configure.c
# Retain Alpine's Q16 HDRI pixel representation and text/color rendering support.
# Ghostscript is neither linked nor installed.
# Module enumeration uses magick.la as a directory marker; use the retained PNG module.
# Without libxml2, the internal SVG renderer (MSVG) is not built: SVG files are only rendered by librsvg.
RUN sed -i 's/TagToCoderModuleName("magick",filename)/TagToCoderModuleName("png",filename)/' MagickCore/module.c \
    && ./configure \
        CFLAGS="$CFLAGS $(cat /build/cflags-arch)" \
        --prefix=/usr \
        --sysconfdir=/etc \
        --enable-shared \
        --disable-static \
        --disable-docs \
        --disable-openmp \
        --disable-opencl \
        --disable-dpc \
        --disable-pipes \
        --disable-cipher \
        --enable-hdri \
        --with-quantum-depth=16 \
        --with-modules \
        --with-fontconfig \
        --with-freetype \
        --with-raqm \
        --with-heic \
        --with-jpeg \
        --with-lcms \
        --with-lzma \
        --with-png \
        --with-rsvg \
        --with-tiff \
        --with-webp \
        --with-zlib \
        --without-autotrace \
        --without-bzlib \
        --without-djvu \
        --without-dmr \
        --without-fftw \
        --without-flif \
        --without-fpx \
        --without-gslib \
        --without-gvc \
        --without-jbig \
        --without-jxl \
        --without-lqr \
        --without-magick-plus-plus \
        --without-openexr \
        --without-openjp2 \
        --without-pango \
        --without-perl \
        --without-raw \
        --without-uhdr \
        --without-wmf \
        --without-x \
        --without-xml \
        --without-zip \
        --without-zstd \
    && make -j"$(getconf _NPROCESSORS_ONLN)" coders_LTLIBRARIES="$IMAGEMAGICK_CODERS" filters_LTLIBRARIES=

USER root
# Install headers in the builder for Imagick, then stage only runtime artifacts.
RUN make coders_LTLIBRARIES="$IMAGEMAGICK_CODERS" filters_LTLIBRARIES= install-strip \
    && make coders_LTLIBRARIES="$IMAGEMAGICK_CODERS" filters_LTLIBRARIES= DESTDIR=/imagemagick-root install-strip \
    && rm -rf /imagemagick-root/usr/include /imagemagick-root/usr/lib/pkgconfig /imagemagick-root/usr/share/doc /imagemagick-root/usr/share/man \
    && rm -f /imagemagick-root/usr/lib/*.la /imagemagick-root/usr/lib/libMagick*.so \
    && find /imagemagick-root/usr/bin -mindepth 1 ! -name magick -delete \
    && install -Dm644 LICENSE /imagemagick-root/usr/share/licenses/imagemagick/LICENSE \
    && printf '%s\n' '<?xml version="1.0" encoding="UTF-8"?>' '<!-- No external delegate is used: policy.xml denies all of them, including the built-in ones. -->' '<delegatemap/>' \
        > /imagemagick-root/etc/ImageMagick-7/delegates.xml

WORKDIR /build/imagick-${IMAGICK_VERSION}
USER builder
# Alpine's php84-pecl-imagick depends on the stock imagemagick package.
# Imagick 3.8.1 probes OpenMP independently of ImageMagick; omit that unused dependency.
RUN sed -i '/AC_MSG_CHECKING(omp_pause_resource_all usability)/,/^  PHP_SUBST(IMAGICK_SHARED_LIBADD)/c\  PHP_SUBST(IMAGICK_SHARED_LIBADD)' config.m4 \
    && phpize84 \
    && ./configure CFLAGS="$CFLAGS $(cat /build/cflags-arch)" --with-php-config=/usr/bin/php-config84 --with-imagick=/usr \
    && make -j"$(getconf _NPROCESSORS_ONLN)" \
    && strip --strip-unneeded modules/imagick.so

USER root
RUN install -Dm755 modules/imagick.so "/imagemagick-root$(php-config84 --extension-dir)/imagick.so" \
    && mkdir -p /imagemagick-root/etc/php84/conf.d \
    && printf 'extension=imagick.so\n' > /imagemagick-root/etc/php84/conf.d/imagick.ini \
    && install -Dm644 LICENSE /imagemagick-root/usr/share/licenses/imagick/LICENSE
COPY ./containers/elabimg/imagemagick/policy.xml /imagemagick-root/etc/ImageMagick-7/policy.xml

##############
# S6 BUILDER #
##############
# https://hub.docker.com/layers/library/alpine/3.25.1/images/sha256-1a661359594e5cb6acc2e7a4197f10dd9aeb44766faca66f25a5a7432b4711b2
FROM alpine@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e AS s6-builder

ARG S6_OVERLAY_VERSION=3.2.1.0
# Pin the published archive checksums; update them together with S6_OVERLAY_VERSION.
# https://github.com/just-containers/s6-overlay/releases/tag/v3.2.1.0
ARG S6_OVERLAY_NOARCH_SHA256=42e038a9a00fc0fef70bf0bc42f625a9c14f8ecdfe77d4ad93281edf717e10c5
ARG S6_OVERLAY_X86_64_SHA256=8bcbc2cada58426f976b159dcc4e06cbb1454d5f39252b3bb0c778ccf71c9435
ARG S6_OVERLAY_ARM_SHA256=1fc849a1a4f099f25b2ebfc6c6fc107a3d8284d1c36a1948c10430b95939409a
ARG S6_OVERLAY_AARCH64_SHA256=c8fd6b1f0380d399422fc986a1e6799f6a287e2cfa24813ad0b6a4fb4fa755cc
# using an explicit default argument for TARGETPLATFORM will override the buildx implicit value
ARG TARGETPLATFORM
ENV TARGETPLATFORM=${TARGETPLATFORM:-linux/amd64}

RUN apk add --no-cache curl xz

# ADD cannot be used cleanly here because the architecture-specific URL needs a shell-computed
# mapping from Docker's TARGETPLATFORM to the architecture names used by s6-overlay.
RUN mkdir -p /s6-root \
    && case "$TARGETPLATFORM" in \
        linux/amd64) ARCHITECTURE=x86_64; S6_OVERLAY_ARCH_SHA256="$S6_OVERLAY_X86_64_SHA256" ;; \
        linux/arm/v7) ARCHITECTURE=arm; S6_OVERLAY_ARCH_SHA256="$S6_OVERLAY_ARM_SHA256" ;; \
        linux/arm64) ARCHITECTURE=aarch64; S6_OVERLAY_ARCH_SHA256="$S6_OVERLAY_AARCH64_SHA256" ;; \
        *) echo "Unsupported TARGETPLATFORM: $TARGETPLATFORM" >&2; exit 1 ;; \
    esac \
    && curl -fsSL -o /tmp/s6-overlay-arch.tar.xz "https://github.com/just-containers/s6-overlay/releases/download/v${S6_OVERLAY_VERSION}/s6-overlay-${ARCHITECTURE}.tar.xz" \
    && curl -fsSL -o /tmp/s6-overlay-noarch.tar.xz "https://github.com/just-containers/s6-overlay/releases/download/v${S6_OVERLAY_VERSION}/s6-overlay-noarch.tar.xz" \
    && printf '%s  %s\n' \
        "$S6_OVERLAY_ARCH_SHA256" /tmp/s6-overlay-arch.tar.xz \
        "$S6_OVERLAY_NOARCH_SHA256" /tmp/s6-overlay-noarch.tar.xz \
        | sha256sum -c - \
    && tar xpJf /tmp/s6-overlay-arch.tar.xz -C /s6-root \
    && tar xpJf /tmp/s6-overlay-noarch.tar.xz -C /s6-root

################
# RUNTIME BASE #
################
# https://hub.docker.com/layers/library/alpine/3.25.1/images/sha256-1a661359594e5cb6acc2e7a4197f10dd9aeb44766faca66f25a5a7432b4711b2
FROM alpine@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e AS runtime-base

# set build version with --build-arg ELABFTW_VERSION=X.Y.Z
ARG ELABFTW_VERSION=dev
ENV ELABFTW_VERSION=$ELABFTW_VERSION

# NGINX
COPY --from=nginx-builder /usr/sbin/nginx /usr/sbin/nginx
COPY --from=nginx-builder /etc/nginx/mime.types /etc/nginx/mime.types
COPY --from=nginx-builder /etc/nginx/fastcgi.conf /etc/nginx/fastcgi.conf
RUN echo 'fastcgi_param ELABFTW_REQUEST_ID $request_id;' >> /etc/nginx/fastcgi.conf \
    && echo '# httpoxy: do not pass the client Proxy header to PHP as HTTP_PROXY' >> /etc/nginx/fastcgi.conf \
    && echo 'fastcgi_param HTTP_PROXY "";' >> /etc/nginx/fastcgi.conf
# END NGINX

# OPENBABEL
COPY --from=openbabel-builder /build/openbabel/build/bin/obabel /usr/local/bin/obabel

# install required packages
# php8-bcmath is required to send emails via Exchange (NTLM authenticator)
# php8-gd is required by mpdf for transparent png
# php8-iconv is required by LdapRecord php library
# php84-xmlwriter is required for multipart uploads with S3
# php84-pecl-zstd stores the body revisions as compressed deltas
# ImageMagick codec/font libraries remain Alpine packages so apk upgrade updates them.
# poppler-utils provides pdftoppm, which renders PDF thumbnails; Ghostscript is not installed
# don't put line comments inside this instruction
RUN apk upgrade -U -a && apk add --no-cache \
    bash \
    fontconfig \
    freetype \
    lcms2 \
    libheif \
    libjpeg-turbo \
    libltdl \
    libpng \
    libraqm \
    librsvg \
    libwebp \
    libwebpdemux \
    libwebpmux \
    nodejs \
    openssl \
    php84 \
    php84-pecl-apcu \
    php84-pecl-zstd \
    php84-bcmath \
    php84-curl \
    php84-ctype \
    php84-dom \
    php84-exif \
    php84-gd \
    php84-gettext \
    php84-fileinfo \
    php84-fpm \
    php84-iconv \
    php84-intl \
    php84-ldap \
    php84-mbstring \
    php84-opcache \
    php84-openssl \
    php84-pdo_mysql \
    php84-redis \
    php84-simplexml \
    php84-session \
    php84-sodium \
    php84-xml \
    php84-xmlwriter \
    php84-zip \
    poppler-utils \
    tiff \
    tzdata \
    xz-libs \
    zlib

# add a symlink to php8
RUN ln -f /usr/bin/php84 /usr/bin/php

ENV TMPDIR=/var/cache/elabftw/php/tmp

# Install the matching libraries, restricted modules, policy and PHP extension together.
COPY --from=imagemagick-builder /imagemagick-root/ /
# MakeThumbnail renders the first page of PDF files with Poppler through this wrapper, which limits its resources.
COPY --chmod=555 ./containers/elabimg/poppler/pdf-thumbnail /usr/local/bin/pdf-thumbnail
# Exercise the installed stack without leaving test fixtures in the image.
# Also make sure that no package brought Ghostscript back.
RUN --mount=type=bind,source=containers/elabimg/imagemagick,target=/tmp/imagemagick-test \
    --mount=type=bind,source=tests/_data/dfn.pdf,target=/tmp/imagemagick-test.pdf \
    --mount=type=bind,from=imagemagick-builder,source=/usr/share/fonts/dejavu/DejaVuSans.ttf,target=/tmp/imagemagick-test-font.ttf \
    ! apk info --exists imagemagick \
    && ! apk info --exists ghostscript \
    && magick -version \
    && TMPDIR=/tmp php84 /tmp/imagemagick-test/smoke-test.php /tmp/imagemagick-test.pdf /tmp/imagemagick-test-font.ttf

###################
# ELABFTW BUILDER #
###################
FROM runtime-base AS app-builder

# this allows to skip the (long) build in dev mode where /elabftw will be bind-mounted anyway
# pass it to build command with --build-arg BUILD_ALL=0
ARG BUILD_ALL=1

# COREPACK
ENV COREPACK_HOME=/var/cache/elabftw/corepack
ENV COREPACK_ENABLE_DOWNLOAD_PROMPT=0
ENV COREPACK_VERSION=0.35.0

# brotli is used to compress assets after yarn build
# npm is to install corepack (which enables yarn)
# php84-phar, unzip is for composer
RUN apk add --no-cache \
    brotli \
    npm \
    php84-phar \
    unzip \
    && mkdir -p "$COREPACK_HOME" \
    && npm install -g corepack@$COREPACK_VERSION \
    && corepack enable

# COMPOSER
RUN mkdir /elabftw
WORKDIR /elabftw
ENV COMPOSER_HOME=/var/cache/elabftw/composer
# https://hub.docker.com/layers/library/composer/2.11.4/images/sha256-9442eb6b7996e29b3df0c27466aef9e5dbb576778964c8aa79319cb299bc81e4
COPY --from=composer@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 /usr/bin/composer /usr/local/bin/composer
# copy PHP dependency manifests first so application source changes don't invalidate this layer
COPY ./composer.json /elabftw
COPY ./composer.lock /elabftw
RUN mkdir -p "$TMPDIR" "$COMPOSER_HOME"

# install PHP dependencies without generating the autoloader yet
RUN if [ "$BUILD_ALL" = "1" ]; then \
        /usr/bin/php84 -d memory_limit=256M /usr/local/bin/composer install --prefer-dist --no-cache --no-progress --no-dev --no-autoloader; \
    fi

# YARN
# Keep the container caches outside the checkout without imposing these paths on Dependabot.
ENV YARN_CACHE_FOLDER=/var/cache/elabftw/yarn/cache \
    YARN_GLOBAL_FOLDER=/var/cache/elabftw/yarn/global \
    YARN_INSTALL_STATE_PATH=/var/cache/elabftw/yarn/install-state.gz \
    YARN_PNP_UNPLUGGED_FOLDER=/var/cache/elabftw/yarn/unplugged \
    YARN_VIRTUAL_FOLDER=/var/cache/elabftw/yarn/__virtual__

# copy JS dependency manifests and the files required by the custom yarn plugin
COPY ./package.json /elabftw
COPY ./yarn.lock /elabftw
COPY ./.yarnrc.yml /elabftw
COPY ./src/tools/yarn-plugin-tinymce.js /elabftw/src/tools/yarn-plugin-tinymce.js
COPY ./src/tools/yarn-plugin-itk.js /elabftw/src/tools/yarn-plugin-itk.js
COPY ./src/scss/_tinymce.scss /elabftw/src/scss/_tinymce.scss
RUN mkdir -p /elabftw/web/assets
COPY ./src/patches /elabftw/src/patches

# install JS dependencies before copying the rest of the application source
RUN if [ "$BUILD_ALL" = "1" ]; then \
        yarn install --immutable; \
    fi

# now copy the application source and build inputs
COPY ./bin /elabftw/bin
COPY ./.babelrc /elabftw
COPY ./builder.js /elabftw
COPY ./node-builder.js /elabftw
COPY ./src /elabftw/src
COPY ./tsconfig.json /elabftw
COPY ./var /elabftw/var
COPY ./web /elabftw/web

# build assets, then generate the final composer autoloader after Parser.php exists
RUN if [ "$BUILD_ALL" = "1" ]; then \
        yarn run buildall:prod \
        && /usr/bin/php84 -d memory_limit=256M /usr/local/bin/composer dump-autoload --no-dev -a \
        && rm -rf /var/cache/elabftw \
        && rm -f .pnp.cjs .pnp.loader.mjs; \
    fi

###########
# RUNTIME #
###########
FROM runtime-base AS runtime

WORKDIR /elabftw

LABEL org.opencontainers.image.description="eLabFTW web service" \
    org.opencontainers.image.documentation="https://github.com/elabftw/elabftw/blob/master/containers/elabimg/README.md" \
    org.opencontainers.image.licenses="AGPL-3.0-only" \
    org.opencontainers.image.source="https://github.com/elabftw/elabftw" \
    org.opencontainers.image.title="eLabFTW" \
    org.opencontainers.image.url="https://www.elabftw.net" \
    org.opencontainers.image.vendor="Deltablot" \
    org.opencontainers.image.version="$ELABFTW_VERSION"

# S6-OVERLAY
# install s6-overlay, our init system
COPY --from=s6-builder /s6-root/ /
# create nginx s6 service
RUN mkdir -p /etc/s6-overlay/s6-rc.d/nginx && echo "longrun" > /etc/s6-overlay/s6-rc.d/nginx/type
COPY ./containers/elabimg/nginx/run /etc/s6-overlay/s6-rc.d/nginx/
RUN touch /etc/s6-overlay/s6-rc.d/user/contents.d/nginx
# create php s6 service
RUN mkdir -p /etc/s6-overlay/s6-rc.d/php && echo "longrun" > /etc/s6-overlay/s6-rc.d/php/type
COPY ./containers/elabimg/php/run /etc/s6-overlay/s6-rc.d/php/
RUN touch /etc/s6-overlay/s6-rc.d/user/contents.d/php
# END S6-OVERLAY

COPY --from=app-builder /elabftw /elabftw
# PHP: add php config after composer step so open_basedir is not an issue
COPY ./containers/elabimg/php/php.ini /etc/php84/php.ini.tpl
RUN rm -f /etc/php84/php.ini && ln -s /run/php/php.ini /etc/php84/php.ini
COPY ./containers/elabimg/php/php-fpm.conf /etc/php84/php-fpm.conf
COPY ./containers/elabimg/php/elabpool.conf /etc/php84/php-fpm.d/elabpool.conf.tpl
# END PHP

# LDAP: keep the runtime configuration on the writable /run tmpfs
RUN mv /etc/openldap/ldap.conf /etc/openldap/ldap.conf.tpl \
    && ln -s /run/openldap/ldap.conf /etc/openldap/ldap.conf

# create invoker service
RUN mkdir -p /etc/s6-overlay/s6-rc.d/invoker && echo "longrun" > /etc/s6-overlay/s6-rc.d/invoker/type
COPY ./containers/elabimg/invoker/run /etc/s6-overlay/s6-rc.d/invoker/
RUN touch /etc/s6-overlay/s6-rc.d/user/contents.d/invoker
# create chronos service
RUN mkdir -p /etc/s6-overlay/s6-rc.d/chronos && echo "longrun" > /etc/s6-overlay/s6-rc.d/chronos/type
COPY ./containers/elabimg/chronos/run /etc/s6-overlay/s6-rc.d/chronos/
RUN touch /etc/s6-overlay/s6-rc.d/user/contents.d/chronos

# declare a default value for these ENV values so they are accessible in php-cli
# they will still be overridden by runtime env, but if they are not declared here, php-cli won't see them ever
ENV PUBCHEM_PUG_URL=https://pubchem.ncbi.nlm.nih.gov/rest/pug
ENV PUBCHEM_PUG_VIEW_URL=https://pubchem.ncbi.nlm.nih.gov/rest/pug_view/data
# END ELABFTW

# NGINX PART 2
# copy nginx config files
COPY ./containers/elabimg/nginx/ /etc/nginx/

COPY ./containers/elabimg/nginx/nginx.conf /etc/nginx/nginx.conf.tpl
RUN rm -f /etc/nginx/nginx.conf && ln -s /run/nginx/nginx.conf /etc/nginx/nginx.conf
COPY ./containers/elabimg/nginx/common.conf /etc/nginx/common.conf.tpl
RUN rm -f /etc/nginx/common.conf && ln -s /run/nginx/common.conf /etc/nginx/common.conf
COPY ./containers/elabimg/nginx/opencloning.conf /etc/nginx/opencloning.conf.tpl
RUN rm -f /etc/nginx/opencloning.conf && ln -s /run/nginx/opencloning.conf /etc/nginx/opencloning.conf
# the healthcheck.sh script checks if nginx replies to requests
# the HEALTHCHECK instruction allows to show healthy/unhealthy in "docker ps" output next to the container name
HEALTHCHECK --interval=15s --timeout=5s --retries=3 --start-interval=5s --start-period=30s CMD sh /etc/nginx/healthcheck.sh
# nginx will run on port 8080
EXPOSE 8080
# END NGINX PART 2

# ENTRYPOINT
# create a oneshot service
RUN mkdir -p /etc/s6-overlay/s6-rc.d/entrypoint && echo "oneshot" > /etc/s6-overlay/s6-rc.d/entrypoint/type
COPY ./containers/elabimg/entrypoint/up /etc/s6-overlay/s6-rc.d/entrypoint/
RUN touch /etc/s6-overlay/s6-rc.d/user/contents.d/entrypoint

# docker-entrypoint.sh must run before nginx and php are started
RUN echo "entrypoint" > /etc/s6-overlay/s6-rc.d/nginx/dependencies
RUN echo "entrypoint" > /etc/s6-overlay/s6-rc.d/php/dependencies
# invoker needs /run/elabftw folder created by entrypoint
RUN echo "entrypoint" > /etc/s6-overlay/s6-rc.d/invoker/dependencies
RUN echo "entrypoint" > /etc/s6-overlay/s6-rc.d/chronos/dependencies

COPY ./containers/elabimg/entrypoint/docker-entrypoint.sh /usr/sbin/docker-entrypoint.sh
# END DOCKER-ENTRYPOINT.SH

# INVOKER
COPY --from=go-builder /app/invoker /usr/local/bin/invoker
RUN chmod 555 /usr/local/bin/invoker

# CHRONOS
COPY --from=go-builder /app/chronos /usr/local/bin/chronos
RUN chmod 555 /usr/local/bin/chronos

# add a helper script to reload services easily
COPY ./containers/elabimg/entrypoint/reload.sh /usr/local/bin/reload
RUN chmod 555 /usr/local/bin/reload

# add a cache busting query param for spreadsheet iframe assets
RUN sed -i -e "s/%REPLACED_AT_BUILD_TIME%/$(openssl rand -hex 4)/" /elabftw/web/spreadsheet.html

# necessary for s6 if running with read-only flag
ENV S6_READ_ONLY_ROOT=1
# stops the container if it doesn't start fine
ENV S6_BEHAVIOUR_IF_STAGE2_FAILS=2

# start s6
ENTRYPOINT ["/init"]
