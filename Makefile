.PHONY: fetch populate validate test deploy

fetch:
	python3 fetchmail.py

populate:
	python3 populate.py

validate:
	php scripts/validate.php

test:
	php tests/run.php
	python3 tests/workflow.py

deploy:
	./deploy.sh
