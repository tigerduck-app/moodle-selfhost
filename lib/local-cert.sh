#!/bin/sh
# Makes the local CA (once) and a server certificate signed by it.
# ./moodle runs this inside the OpenSSL image, so nothing needs installing on the host:
#
#   local-cert.sh <subjectAltName> <days>
#
# Mounts:
#   /ca   the CA folder: rootCA.pem and rootCA-key.pem (mkcert's file names). Created
#         here if it is writable and empty; read-only when it is mkcert's CA.
#   /out  where cert.pem and key.pem go.
#
# The CA is kept across reissues, so devices only need to trust it once.
# The server certificate follows Apple's rules for TLS certificates (which also satisfy
# Android and browsers): names only in subjectAltName, extendedKeyUsage serverAuth,
# SHA-256, at most 825 days.
set -eu

san="$1"
days="$2"
umask 077

if [ ! -f /ca/rootCA.pem ] || [ ! -f /ca/rootCA-key.pem ]; then
  if [ -e /ca/rootCA.pem ] || [ -e /ca/rootCA-key.pem ]; then
    echo "local-cert: /ca has only one of rootCA.pem and rootCA-key.pem; refusing to overwrite it" >&2
    exit 1
  fi
  stamp="$(date -u +%Y-%m-%d) $(openssl rand -hex 3)"
  openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-256 -out /ca/rootCA-key.pem
  openssl req -x509 -new -key /ca/rootCA-key.pem -sha256 -days 3650 \
    -subj "/O=TigerDuck development/CN=TigerDuck Moodle local CA $stamp" \
    -addext "basicConstraints=critical,CA:TRUE,pathlen:0" \
    -addext "keyUsage=critical,keyCertSign,cRLSign" \
    -addext "subjectKeyIdentifier=hash" \
    -out /ca/rootCA.pem
  chmod 644 /ca/rootCA.pem
  echo "local-cert: made a new CA: TigerDuck Moodle local CA $stamp"
fi

work="$(mktemp -d)"
first_name="$(printf '%s' "$san" | cut -d, -f1 | cut -d: -f2-)"

cat > "$work/ext.cnf" <<EOF
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature
extendedKeyUsage = serverAuth
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid
subjectAltName = $san
EOF

openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-256 -out "$work/key.pem"
openssl req -new -key "$work/key.pem" -subj "/O=TigerDuck development/CN=$first_name" -out "$work/req.csr"
openssl x509 -req -in "$work/req.csr" -CA /ca/rootCA.pem -CAkey /ca/rootCA-key.pem \
  -set_serial "0x$(openssl rand -hex 16)" -days "$days" -sha256 \
  -extfile "$work/ext.cnf" -out "$work/cert.pem" 2>/dev/null

openssl verify -CAfile /ca/rootCA.pem "$work/cert.pem" >/dev/null
chmod 644 "$work/cert.pem"
mv -f "$work/key.pem" /out/key.pem
mv -f "$work/cert.pem" /out/cert.pem
rm -rf "$work"
echo "local-cert: issued a $days-day certificate for $san"
