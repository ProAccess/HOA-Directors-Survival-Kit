# Database dump helper shared by the server-side backup scripts. Not run directly:
# deploy_common.sh streams it ahead of vps_backup.sh, and vps_offsite_backup.sh
# sources it from the deployed scripts folder.

# hoakit_db_dump <code_path> <output_file>
#
# Dumps DB_NAME from <code_path>/.env to <output_file>: plain SQL, or gzip when the
# name ends in .gz. The file is replaced only after a complete dump. Credentials
# reach mysqldump through a private options file, so the password never appears
# in the process list. --skip-dump-date keeps an unchanged database byte-identical,
# so the off-site backup stores it only once.
hoakit_db_dump() (
    set -euo pipefail
    code_path="${1%/}"
    output="$2"
    options_file=""
    trap 'rm -f "$options_file" "$output.partial"' EXIT

    # .env values are read literally (unquoted, as on the server); surrounding quotes are removed.
    env_value() {
        local line
        line=$(grep -E "^$1=" "$code_path/.env" | tail -n 1 || true)
        line="${line#*=}"
        line="${line%$'\r'}"
        if [[ "$line" == \"*\" || "$line" == \'*\' ]]; then
            line="${line:1:${#line}-2}"
        fi
        printf '%s' "$line"
    }
    # MySQL option files strip one pair of surrounding quotes and treat backslash as an
    # escape, so wrap the value in quotes and double its backslashes. Inner quotes are
    # kept as they are.
    option_value() {
        printf '"%s"' "${1//\\/\\\\}"
    }

    db_name=$(env_value DB_NAME)
    if [[ -z "$db_name" ]]; then
        echo "DB_NAME is not set in $code_path/.env" >&2
        exit 1
    fi
    if ! command -v mysqldump >/dev/null 2>&1; then
        echo "mysqldump is not installed on the server (install the MySQL client tools)." >&2
        exit 1
    fi
    db_host=$(env_value DB_HOST)
    db_port=$(env_value DB_PORT)
    options_file=$(mktemp)
    chmod 600 "$options_file"
    {
        echo "[client]"
        echo "user=$(option_value "$(env_value DB_USER)")"
        echo "password=$(option_value "$(env_value DB_PASSWORD)")"
        echo "host=$(option_value "${db_host:-127.0.0.1}")"
        echo "port=${db_port:-3306}"
    } > "$options_file"

    if [[ "$output" == *.gz ]]; then
        mysqldump --defaults-extra-file="$options_file" --single-transaction --routines --triggers \
            --no-tablespaces --skip-dump-date "$db_name" | gzip > "$output.partial"
    else
        mysqldump --defaults-extra-file="$options_file" --single-transaction --routines --triggers \
            --no-tablespaces --skip-dump-date "$db_name" > "$output.partial"
    fi
    chmod 600 "$output.partial"
    mv "$output.partial" "$output"
)
