import logging

# Refusals and failures are expected here; keep them out of the test output.
logging.getLogger('cas_client').addHandler(logging.NullHandler())
