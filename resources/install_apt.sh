######################### INCLUSION LIB ##########################
BASE_DIR=$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )
wget https://raw.githubusercontent.com/NebzHB/dependance.lib/master/dependance.lib --no-cache -O ${BASE_DIR}/dependance.lib &>/dev/null
PLUGIN=$(basename "$(realpath ${BASE_DIR}/..)")
LANG_DEP=en
TIMED=1
. ${BASE_DIR}/dependance.lib
##################################################################
wget https://raw.githubusercontent.com/NebzHB/dependance.lib/master/pyenv.lib --no-cache -O ${BASE_DIR}/pyenv.lib &>/dev/null
. ${BASE_DIR}/pyenv.lib
##################################################################

# TARGET_PYTHON_VERSION="3.11"
# VENV_DIR=${BASE_DIR}/venv
# APT_PACKAGES="first1 second2"

# A package of the venv without its RECORD file can't be upgraded by pip ("uninstall-no-record-file"),
# and pyenv.lib keeps the venv while the Python version is the same: each installation would fail.
# Remove such a venv, launchInstall creates it again.
for distInfo in "${BASE_DIR:?}"/venv/lib/python3*/site-packages/*.dist-info; do
  if [ -d "$distInfo" ] && [ ! -f "$distInfo/RECORD" ]; then
    echo "** venv damaged ($(basename "$distInfo")), it will be created again **"
    rm -rf "${BASE_DIR:?}/venv"
    break
  fi
done

launchInstall