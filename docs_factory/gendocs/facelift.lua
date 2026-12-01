-- Compatibility entry point for existing documents that reference the former filter name.
local directory = PANDOC_SCRIPT_FILE:match('^(.*)/[^/]+$') or '.'
return dofile(directory .. '/makeup.lua')
