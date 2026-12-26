.PHONY: dependencies update-dependencies css test docker

dependencies: docker
	@docker compose run --rm gislercms composer install

update-dependencies: docker
	@docker compose run --rm gislercms composer update

css: docker
	@docker compose run --rm gislercms ./build_css.sh

test:
	@docker compose down
	@docker compose up -d
	@sleep 10
	@-mv config/local.php config/local.php.bak
	@docker compose run --rm gislercms vendor/bin/bdi detect drivers
	@docker compose run --rm gislercms ./vendor/bin/phpunit --testdox tests; status=$$?; \
	    rm -f config/local.php; \
	    [ ! -f config/local.php.bak ] || mv config/local.php.bak config/local.php; \
	    exit $$status

docker:
	@docker compose build
