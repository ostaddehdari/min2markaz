#!/usr/bin/env python3
"""Build a DirectAdmin staging ZIP from a tested complete working tree.
Run npm ci / npm run build and php tools/build-mind2-standalone.php first.
No live database, .env, PHP vendor, uploads or credentials are copied.
"""
import argparse, hashlib, json, pathlib, re, zipfile

# Match the 1.0.1 updater allowlist: it replaces each managed path in full.
MANAGED = (
    "app", "bootstrap/app.php", "bootstrap/providers.php", "config",
    "database/migrations", "resources", "routes", "public/assets", "public/css",
    "public/js", "public/vendor", "composer.json", "composer.lock", "VERSION",
)
BUILD_DEST = "public/assets/mind2-build"
TEMPLATE_DEST = "resources/mind2-builder/runtime-template.zip"
TEMPLATE_MARKER = "resources/mind2-builder/runtime-template.version"

def build(root: pathlib.Path, output: pathlib.Path):
    root, output = root.resolve(), output.resolve()
    version = (root / "VERSION").read_text().strip()
    if not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?", version):
        raise ValueError("Invalid VERSION")
    build_dir = root / "public/mind2-build"
    manifest = json.loads((build_dir / "manifest.json").read_text())
    required = {f"resources/mind2-builder/frontend/{name}.jsx" for name in ("main", "editor", "management")}
    if not required.issubset(manifest):
        raise ValueError("The React build is incomplete")
    assets = set()
    for chunk in manifest.values():
        assets.update([chunk["file"], *chunk.get("css", []), *chunk.get("assets", [])])
        for imported in chunk.get("imports", []) + chunk.get("dynamicImports", []):
            if imported not in manifest:
                raise ValueError(f"Unknown manifest import: {imported}")
    for path in assets:
        posix = pathlib.PurePosixPath(path)
        if posix.is_absolute() or ".." in posix.parts or not (build_dir / path).is_file() or (build_dir / path).is_symlink():
            raise ValueError(f"Invalid asset: {path}")
    template = root / "storage/app/private/mind2-standalone-template.zip"
    with zipfile.ZipFile(template) as z:
        if z.testzip() is not None:
            raise ValueError("Invalid standalone template ZIP")
        names = set(z.namelist())
        forbidden = {".env", "site.json", "SETUP-KEY.txt", "INSTALL-KEY.txt", "storage/app/private/connection.enc", "storage/app/private/runtime-key"}
        if names & forbidden:
            raise ValueError("Standalone template contains installation-specific material")
        standalone = json.loads(z.read("public/mind2-build/manifest.json"))
        for key, chunk in standalone.items():
            if manifest.get(key) != chunk:
                raise ValueError(f"Standalone asset manifest differs from current build: {key}")
            for asset in [chunk["file"], *chunk.get("css", []), *chunk.get("assets", [])]:
                if z.read("public/mind2-build/" + asset) != (build_dir / asset).read_bytes():
                    raise ValueError("Standalone asset bytes differ from current build")
        if "resources/mind2-builder/frontend/main.jsx" not in standalone:
            raise ValueError("Standalone site build missing")

    contents = {}
    def add_file(p, relative):
        if p.is_symlink() or not p.is_file():
            raise ValueError(f"Non-regular file in deployment source: {relative}")
        if any(part in (".git", ".env", "INSTALL-KEY.txt", "node_modules") or part.startswith(".env.") for part in pathlib.PurePosixPath(relative).parts):
            raise ValueError(f"Forbidden file in managed tree: {relative}")
        contents[relative] = p
    for relative in (*MANAGED, "artisan"):
        path = root / relative
        if relative == "public/vendor" and not path.exists():
            continue  # the previous release has no public/vendor; create a placeholder
        if not path.exists() or path.is_symlink():
            raise ValueError(f"Required source path absent: {relative}")
        if path.is_file():
            add_file(path, relative)
        else:
            for p in sorted(path.rglob("*")):
                rel = p.relative_to(root).as_posix()
                if rel.startswith(BUILD_DEST+"/") or rel in [TEMPLATE_DEST,TEMPLATE_MARKER] or rel == BUILD_DEST:
                    continue  # take only fresh generated artifacts, not stale output
                if p.is_symlink():
                    raise ValueError(f"Symbolic link in managed source: {rel}")
                if p.is_file():
                    add_file(p, rel)
    for f in sorted(assets | {"manifest.json"}):
        add_file(build_dir / f, BUILD_DEST + "/" + f)
    for src, dst in [('editor-enhancer.js','editor-enhancer-v1.0.3.js'),('editor-enhancer.css','editor-enhancer-v1.0.3.css'),('site-settings-runtime.js','site-settings-runtime-v1.0.5.js')]:
        add_file(root/'resources/mind2-builder/frontend'/src, BUILD_DEST+'/assets/'+dst)
    add_file(template, TEMPLATE_DEST)
    literal = {
        BUILD_DEST + "/release-version.txt": (version+"\n").encode(),
        TEMPLATE_MARKER: (version+"\n").encode(),
    }
    if not any(x.startswith("public/vendor/") for x in contents):
        literal["public/vendor/.gitkeep"] = b""
    guide=root/"UPDATE-GIT.fa.md"
    if guide.is_file():
        add_file(guide, "UPDATE-GIT.fa.md")
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite: {output}")
    output.parent.mkdir(parents=True, exist_ok=True)
    prefix="min2markaz/"
    hashes=[]
    with zipfile.ZipFile(output,"x",compression=zipfile.ZIP_DEFLATED,compresslevel=6) as z:
        for relative,p in sorted(contents.items()):
            data=p.read_bytes()
            hashes.append(hashlib.sha256(data).hexdigest()+"  "+relative+"\n")
            z.write(p,prefix+relative)
        for relative,data in literal.items():
            hashes.append(hashlib.sha256(data).hexdigest()+"  "+relative+"\n")
            z.writestr(prefix+relative,data)
        z.writestr(prefix+"STAGING.sha256","".join(sorted(hashes)))
    with zipfile.ZipFile(output) as z:
        assert z.testzip() is None
        for line in z.read(prefix+"STAGING.sha256").decode().splitlines():
            sha,rel=line.split("  ",1)
            assert hashlib.sha256(z.read(prefix+rel)).hexdigest()==sha
    print(f"{output.name}: {output.stat().st_size} bytes, sha256={hashlib.sha256(output.read_bytes()).hexdigest()}")

if __name__ == "__main__":
    parser=argparse.ArgumentParser()
    parser.add_argument("--root",type=pathlib.Path,default=pathlib.Path(__file__).resolve().parents[1])
    parser.add_argument("--output",required=True,type=pathlib.Path)
    args=parser.parse_args()
    build(args.root,args.output)
