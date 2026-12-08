#!/usr/bin/env bash
# 和裕物业服务平台 - 启动脚本
# 同时启动主站（8801）与合作方停车与门禁联调服务（8802）

set -e

cd "$(dirname "$0")"

php_bin="../php81/php.exe"

echo "============================================================"
echo "  和裕物业服务平台 启动"
echo "  主站            http://127.0.0.1:8801"
echo "  合作方联调服务  http://127.0.0.1:8802"
echo "============================================================"
echo

if [ ! -f "$php_bin" ]; then
    echo "[错误] 未找到便携 PHP：$php_bin"
    exit 1
fi

"$php_bin" -S 127.0.0.1:8801 -t public &
MAIN_PID=$!
echo "主站已启动，PID ${MAIN_PID}"

"$php_bin" -S 127.0.0.1:8802 -t "../partner-hyprop-bridge/public" &
BRIDGE_PID=$!
echo "合作方联调服务已启动，PID ${BRIDGE_PID}"

echo
echo "按 Ctrl+C 停止全部服务。"

trap 'kill ${MAIN_PID} ${BRIDGE_PID} 2>/dev/null; exit 0' INT TERM

wait
