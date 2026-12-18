package app.espai.webservice.season;

import app.espai.dao.Events;
import app.espai.dao.ProductionTypes;
import app.espai.dao.Productions;
import app.espai.dao.SeasonProductions;
import app.espai.dao.Seasons;
import app.espai.dto.GroupedProductionResultDTOConverter;
import app.espai.dto.ProductionDTOConverter;
import app.espai.filter.SeasonProductionFilter;
import app.espai.model.Production;
import app.espai.model.ProductionType;
import app.espai.model.Season;
import app.espai.sdk.model.GroupedProductionResultDTO;
import app.espai.sdk.model.ProductionDTO;
import app.espai.search.EventIndexManager;
import app.espai.search.EventSearchQuery;
import app.espai.search.GroupedProductionResult;
import app.espai.search.SearchFacet;
import app.espai.search.SearchResult;
import app.espai.webservice.auth.RequireManager;
import jakarta.enterprise.context.RequestScoped;
import jakarta.inject.Inject;
import jakarta.ws.rs.GET;
import jakarta.ws.rs.POST;
import jakarta.ws.rs.Path;
import jakarta.ws.rs.PathParam;
import jakarta.ws.rs.Produces;
import jakarta.ws.rs.QueryParam;
import jakarta.ws.rs.core.MediaType;
import jakarta.ws.rs.core.Response;
import java.io.IOException;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.util.List;

/**
 *
 * @author rborowski
 */
@RequestScoped
@Path("season/{seasonId}/productions")
@Produces(MediaType.APPLICATION_JSON)
public class SeasonProductionWebservice {

  @Inject
  private Seasons seasons;

  @Inject
  private Productions productions;

  @Inject
  private ProductionTypes productionTypes;

  @Inject
  private Events events;

  @Inject
  private SeasonProductions seasonProductions;

  @Inject
  private ProductionDTOConverter productionConverter;
  
  @Inject
  private EventIndexManager eventIndexManager;
  
  @Inject
  private GroupedProductionResultDTOConverter resultConverter;

  @GET
  @Path("{productionId}")
  @RequireManager
  public Response get(
          @PathParam("seasonId") long seasonId,
          @PathParam("productionId") long productionId) {

    Season season = seasons.get(seasonId);
    Production production = productions.get(productionId);

    SeasonProductionFilter filter = new SeasonProductionFilter();
    filter.setSeason(season);
    filter.setProduction(production);

    if (seasonProductions.list(filter).getTotalNumberOfResults() == 0) {
      return Response.status(Response.Status.NOT_FOUND).build();
    }

    return Response.ok(productionConverter.toDTO(production)).build();
  }

  @GET
  public List<ProductionDTO> list(
          @PathParam("seasonId") Long seasonId,
          @QueryParam("productionTypeId") Long productionTypeId,
          @QueryParam("since") String sinceParam) {

    Season season = seasons.get(seasonId);

    LocalDate since = LocalDate.now();
    if (sinceParam != null && sinceParam.matches("\\d{4}-\\d{2}-\\d{2}")) {
      since = LocalDate.parse(sinceParam, DateTimeFormatter.ISO_DATE);
    }

    ProductionType productionType = null;
    if (productionTypeId != null) { 
      productionType = productionTypes.get(productionTypeId);
    }
    
    List<Production> productionList = events.listDistinctProductions(season, productionType, since);

    return productionList.stream().map(p -> productionConverter.toDTO(p)).toList();
  }
  
  @POST
  @Path("/search")
  public SearchResult<GroupedProductionResultDTO> search(
          @PathParam("seasonId") Long seasonId, 
          EventSearchQuery searchQuery) 
          throws IOException{
    
    searchQuery.setSeason(seasonId);
    
    SearchResult<GroupedProductionResult> searchResult = 
            eventIndexManager.searchGroupedByProduction(searchQuery);
    
    SearchResult<GroupedProductionResultDTO> resultDTO = new SearchResult<>();
    resultDTO.setSearchQuery(searchResult.getSearchQuery());
    resultDTO.setTotal(searchResult.getTotal());
    resultDTO.setItems(searchResult.getItems().stream()
            .map(i -> resultConverter.toDTO(i)).toList());
    
    return resultDTO;
  }
  
  @GET
  @Path("/search/facets")
  public List<SearchFacet> search(@PathParam("seasonId") Long seasonId) throws IOException{
    
    EventSearchQuery searchQuery = new EventSearchQuery();
    searchQuery.setSeason(seasonId);
    
    return eventIndexManager.getFacetsOnly(searchQuery);
  }
}
