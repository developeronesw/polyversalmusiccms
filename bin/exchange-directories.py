#!/usr/bin/env python3
"""Linux atomic directory exchange. Fail closed if the filesystem lacks support."""
import ctypes
import os
import sys
if len(sys.argv) != 3:
    sys.exit(2)
a, b = map(os.fsencode, sys.argv[1:])
libc = ctypes.CDLL(None, use_errno=True)
fn = libc.renameat2
fn.argtypes = [ctypes.c_int, ctypes.c_char_p, ctypes.c_int, ctypes.c_char_p, ctypes.c_uint]
fn.restype = ctypes.c_int
if fn(-100, a, -100, b, 2):
    err = ctypes.get_errno()
    raise OSError(err, os.strerror(err))
